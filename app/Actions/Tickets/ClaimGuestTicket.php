<?php

namespace App\Actions\Tickets;

use App\Models\Customer;
use App\Models\Ticket;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ClaimGuestTicket
{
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

            if ($ticket === null
                || EmailAddress::normalize($ticket->requester_email) !== EmailAddress::normalize($customer->email)) {
                return null;
            }

            $ticket->update([
                'customer_id' => $customer->id,
                'company_id' => $customer->company_id ?? $ticket->company_id,
                'tracking_token' => (string) Str::uuid(),
            ]);

            return $ticket->refresh();
        });
    }
}
