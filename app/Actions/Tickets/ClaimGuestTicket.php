<?php

namespace App\Actions\Tickets;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\TicketEventType;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;

class ClaimGuestTicket
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    public function canClaim(Customer $customer, Ticket $ticket): bool
    {
        return $customer->hasVerifiedEmail()
            && $ticket->customer_id === null
            && EmailAddress::normalize($ticket->requester_email) === EmailAddress::normalize($customer->email);
    }

    public function execute(Customer $customer, string $trackingToken): ?Ticket
    {
        $token = trim($trackingToken);

        if (! $customer->hasVerifiedEmail() || $token === '') {
            return null;
        }

        return DB::transaction(function () use ($customer, $token): ?Ticket {
            $ticket = Ticket::query()
                ->where('tracking_token', $token)
                ->whereNull('customer_id')
                ->lockForUpdate()
                ->first();

            if ($ticket === null || ! $this->canClaim($customer, $ticket)) {
                return null;
            }

            return $this->claimLockedTicket($customer, $ticket);
        });
    }

    private function claimLockedTicket(Customer $customer, Ticket $ticket): Ticket
    {
        $previousAssigneeId = $ticket->assignee_id;
        $previousAssigneeName = $this->findAssigneeName($previousAssigneeId);
        $assigneeId = $this->resolveCompatibleAssigneeId($customer->company_id, $previousAssigneeId);

        $ticket->update([
            'customer_id' => $customer->id,
            'assignee_id' => $assigneeId,
            'tracking_token' => null,
        ]);

        $this->recordTicketEvent->execute(
            ticket: $ticket,
            type: TicketEventType::Claimed,
            actor: $customer,
        );

        if ($previousAssigneeId !== null && $assigneeId === null) {
            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::Assigned,
                actor: $customer,
                payload: [
                    'from_assignee_id' => $previousAssigneeId,
                    'from_assignee_name' => $previousAssigneeName,
                    'to_assignee_id' => null,
                    'to_assignee_name' => null,
                    'reason' => 'company_scope_mismatch',
                ],
            );
        }

        return $ticket->refresh();
    }

    private function findAssigneeName(?int $assigneeId): ?string
    {
        if ($assigneeId === null) {
            return null;
        }

        $name = User::query()->whereKey($assigneeId)->value('name');

        return is_string($name) ? $name : null;
    }

    private function resolveCompatibleAssigneeId(?int $companyId, ?int $assigneeId): ?int
    {
        if ($assigneeId === null) {
            return null;
        }

        $isEligible = User::query()
            ->eligibleAssigneesFor($companyId)
            ->whereKey($assigneeId)
            ->exists();

        return $isEligible ? $assigneeId : null;
    }
}
