<?php

namespace App\Actions\Tickets;

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;

class ClaimGuestTicket
{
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

            $assigneeId = $ticket->assignee_id;

            if ($assigneeId !== null
                && ! User::query()->eligibleAssigneesFor($customer->company_id)->whereKey($assigneeId)->exists()) {
                $assigneeId = null;
            }

            $ticket->update([
                'customer_id' => $customer->id,
                'assignee_id' => $assigneeId,
                'tracking_token' => null,
            ]);

            return $ticket->refresh();
        });
    }
}
