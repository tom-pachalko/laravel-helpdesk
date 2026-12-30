<?php

namespace App\Actions\Tickets;

use App\Contracts\Attachments\StoresMessageAttachments;
use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\StatusTransitionSource;
use App\Enums\TicketEventType;
use App\Enums\TicketStatus;
use App\Events\CustomerRepliedToTicket;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class AddCustomerReply
{
    public function __construct(
        private readonly TransitionTicketStatus $transitionTicketStatus,
        private readonly StoresMessageAttachments $storeMessageAttachments,
        private readonly RecordsTicketEvents $recordTicketEvent,
    ) {}

    /**
     * @param  array<int|string, mixed>  $attachments
     */
    public function execute(
        Customer $customer,
        Ticket $ticket,
        string $body,
        array $attachments = [],
    ): Message {
        return DB::transaction(function () use ($customer, $ticket, $body, $attachments): Message {
            $message = Message::query()->create([
                'ticket_id' => $ticket->id,
                'customer_id' => $customer->id,
                'user_id' => null,
                'body' => trim($body),
                'is_internal' => false,
            ]);

            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::CustomerReplied,
                actor: $customer,
                payload: [
                    'message_id' => $message->id,
                    'attachments_count' => count($attachments),
                ],
            );

            $target = match ($ticket->status) {
                TicketStatus::WaitingCustomer, TicketStatus::Resolved => TicketStatus::InProgress,
                TicketStatus::Closed => TicketStatus::Open,
                default => null,
            };

            if ($target !== null) {
                $this->transitionTicketStatus->execute(
                    ticket: $ticket,
                    to: $target,
                    actor: $customer,
                    source: StatusTransitionSource::CustomerReply,
                );
            } else {
                $ticket->touch();
            }

            $this->storeMessageAttachments->execute($message, $attachments);

            CustomerRepliedToTicket::dispatch($ticket->refresh(), $message, $customer);

            return $message;
        });
    }
}
