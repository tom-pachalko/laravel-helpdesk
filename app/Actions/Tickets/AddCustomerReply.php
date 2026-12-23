<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class AddCustomerReply
{
    public function __construct(private readonly TransitionTicketStatus $transitionTicketStatus) {}

    public function execute(Customer $customer, Ticket $ticket, string $body): Message
    {
        return DB::transaction(function () use ($customer, $ticket, $body): Message {
            $message = Message::query()->create([
                'ticket_id' => $ticket->id,
                'customer_id' => $customer->id,
                'user_id' => null,
                'body' => trim($body),
                'is_internal' => false,
            ]);

            $target = match ($ticket->status) {
                TicketStatus::WaitingCustomer, TicketStatus::Resolved => TicketStatus::InProgress,
                TicketStatus::Closed => TicketStatus::Open,
                default => null,
            };

            if ($target !== null) {
                $this->transitionTicketStatus->execute($ticket, $target);
            } else {
                $ticket->touch();
            }

            return $message;
        });
    }
}
