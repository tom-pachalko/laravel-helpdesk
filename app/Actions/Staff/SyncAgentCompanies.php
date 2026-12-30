<?php

namespace App\Actions\Staff;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\Role;
use App\Enums\TicketEventType;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SyncAgentCompanies
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    /**
     * @param  array<int, int|string>  $companyIds
     */
    public function execute(User $staff, array $companyIds, ?User $actor = null): User
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $companyIds)));

        return DB::transaction(function () use ($staff, $normalizedIds, $actor): User {
            if (! $staff->is_active) {
                $this->clearAssignedTickets(
                    $staff->assignedTickets()->get(),
                    $staff,
                    $actor,
                    'staff_deactivated',
                );
            }

            if ($staff->role === Role::Admin) {
                $staff->companies()->sync([]);

                return $staff->refresh();
            }

            $staff->companies()->sync($normalizedIds);

            $incompatibleTickets = Ticket::query()
                ->where('assignee_id', $staff->id)
                ->whereHas('customer', function (Builder $query) use ($normalizedIds): void {
                    $query->whereNotNull('company_id');

                    if ($normalizedIds !== []) {
                        $query->whereNotIn('company_id', $normalizedIds);
                    }
                })
                ->get();

            $this->clearAssignedTickets($incompatibleTickets, $staff, $actor, 'company_scope_mismatch');

            return $staff->refresh();
        });
    }

    /**
     * @param  Collection<int, Ticket>  $tickets
     */
    private function clearAssignedTickets($tickets, User $previousAssignee, ?User $actor, string $reason): void
    {
        if ($tickets->isEmpty()) {
            return;
        }

        Ticket::query()
            ->whereKey($tickets->modelKeys())
            ->update(['assignee_id' => null]);

        foreach ($tickets as $ticket) {
            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::Assigned,
                actor: $actor,
                payload: [
                    'from_assignee_id' => $previousAssignee->id,
                    'from_assignee_name' => $previousAssignee->name,
                    'to_assignee_id' => null,
                    'to_assignee_name' => null,
                    'reason' => $reason,
                ],
            );
        }
    }
}
