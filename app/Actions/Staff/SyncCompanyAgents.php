<?php

namespace App\Actions\Staff;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\Role;
use App\Enums\TicketEventType;
use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SyncCompanyAgents
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    /**
     * @param  array<int, int|string>  $agentIds
     */
    public function execute(Company $company, array $agentIds, ?User $actor = null): Company
    {
        $normalizedIds = array_values(array_unique(array_map('intval', $agentIds)));

        return DB::transaction(function () use ($company, $normalizedIds, $actor): Company {
            $validAgentIds = $normalizedIds === []
                ? []
                : User::query()
                    ->where('role', Role::Agent)
                    ->whereIn('id', $normalizedIds)
                    ->pluck('id')
                    ->map(static fn (mixed $id): int => (int) $id)
                    ->all();

            $previousAgentIds = $company->users()
                ->where('role', Role::Agent)
                ->pluck('users.id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            $detachedAgentIds = array_values(array_diff($previousAgentIds, $validAgentIds));

            $company->users()->sync($validAgentIds);

            if ($detachedAgentIds !== []) {
                $affectedTickets = Ticket::query()
                    ->with('assignee:id,name')
                    ->whereIn('assignee_id', $detachedAgentIds)
                    ->whereHas('customer', fn (Builder $query) => $query->where('company_id', $company->id))
                    ->get();

                if ($affectedTickets->isNotEmpty()) {
                    Ticket::query()
                        ->whereKey($affectedTickets->modelKeys())
                        ->update(['assignee_id' => null]);

                    foreach ($affectedTickets as $ticket) {
                        $this->recordTicketEvent->execute(
                            ticket: $ticket,
                            type: TicketEventType::Assigned,
                            actor: $actor,
                            payload: [
                                'from_assignee_id' => $ticket->assignee_id,
                                'from_assignee_name' => $ticket->assignee?->name,
                                'to_assignee_id' => null,
                                'to_assignee_name' => null,
                                'reason' => 'company_scope_mismatch',
                            ],
                        );
                    }
                }
            }

            return $company->refresh();
        });
    }
}
