<?php

namespace App\Actions\Tickets;

use App\Enums\Role;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AssignTicket
{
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

    public function execute(Ticket $ticket, ?User $assignee): Ticket
    {
        if ($assignee !== null && ! $this->isEligibleAssignee($ticket, $assignee)) {
            throw new InvalidArgumentException('Selected staff user is not eligible to be assigned to this ticket.');
        }

        return DB::transaction(function () use ($ticket, $assignee): Ticket {
            $ticket->update([
                'assignee_id' => $assignee?->id,
            ]);

            return $ticket->refresh();
        });
    }
}
