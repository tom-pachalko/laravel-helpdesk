<?php

namespace App\Actions\Tickets;

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateCustomerTicket
{
    public function execute(Customer $customer, string $subject, string $body): Ticket
    {
        return DB::transaction(function () use ($customer, $subject, $body): Ticket {
            $ticket = Ticket::query()->create([
                'company_id' => $customer->company_id,
                'customer_id' => $customer->id,
                'assignee_id' => null,
                'subject' => trim($subject),
                'status' => TicketStatus::Open,
                'priority' => TicketPriority::Medium,
                'requester_name' => $customer->name,
                'requester_email' => EmailAddress::normalize($customer->email),
                'tracking_token' => (string) Str::uuid(),
            ]);

            Message::query()->create([
                'ticket_id' => $ticket->id,
                'customer_id' => $customer->id,
                'user_id' => null,
                'body' => trim($body),
                'is_internal' => false,
            ]);

            return $ticket;
        });
    }
}
