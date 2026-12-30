<?php

namespace App\Actions\Tickets;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\Role;
use App\Enums\TicketEventType;
use App\Events\TicketAssigned;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AssignTicket
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    public function isEligibleAssignee(Ticket $ticket, User $candidate): bool
    {
        if (! $candidate->is_active) {
            return false;
        }

        $companyId = $ticket->resolvedCompanyId();

        if ($candidate->role === Role::Admin || $companyId === null) {
            return true;
        }

        if ($candidate->relationLoaded('companies')) {
            return $candidate->companies->contains('id', $companyId);
        }

        return $candidate->companies()->whereKey($companyId)->exists();
    }

    public function execute(Ticket $ticket, ?User $assignee, ?User $actor = null): Ticket
    {
        if ($assignee !== null && ! $this->isEligibleAssignee($ticket, $assignee)) {
            throw new InvalidArgumentException('Selected staff user is not eligible to be assigned to this ticket.');
        }

        if ($ticket->assignee_id === $assignee?->id) {
            return $ticket;
        }

        return DB::transaction(function () use ($ticket, $assignee, $actor): Ticket {
            $fromAssigneeId = $ticket->assignee_id;
            $fromAssigneeName = $this->resolveAssigneeName($ticket, $fromAssigneeId);

            $ticket->update([
                'assignee_id' => $assignee?->id,
            ]);

            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::Assigned,
                actor: $actor,
                payload: [
                    'from_assignee_id' => $fromAssigneeId,
                    'from_assignee_name' => $fromAssigneeName,
                    'to_assignee_id' => $assignee?->id,
                    'to_assignee_name' => $assignee?->name,
                ],
            );

            $updated = $ticket->refresh();

            TicketAssigned::dispatch($updated, $assignee, $actor);

            return $updated;
        });
    }

    private function resolveAssigneeName(Ticket $ticket, ?int $assigneeId): ?string
    {
        if ($assigneeId === null) {
            return null;
        }

        if ($ticket->relationLoaded('assignee')) {
            return $ticket->assignee?->name;
        }

        $name = User::query()->whereKey($assigneeId)->value('name');

        return is_string($name) ? $name : null;
    }
}
