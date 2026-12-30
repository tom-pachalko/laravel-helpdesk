<?php

namespace App\Actions\Tickets;

use App\Contracts\Attachments\StoresMessageAttachments;
use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\TicketEventType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\TicketCreated;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;

class CreateCustomerTicket
{
    public function __construct(
        private readonly StoresMessageAttachments $storeMessageAttachments,
        private readonly RecordsTicketEvents $recordTicketEvent,
    ) {}

    /**
     * @param  array<int|string, mixed>  $attachments
     */
    public function execute(
        Customer $customer,
        string $subject,
        string $body,
        array $attachments = [],
    ): Ticket {
        return DB::transaction(function () use ($customer, $subject, $body, $attachments): Ticket {
            $ticket = Ticket::query()->create([
                'customer_id' => $customer->id,
                'assignee_id' => null,
                'subject' => trim($subject),
                'status' => TicketStatus::Open,
                'priority' => TicketPriority::Medium,
                'requester_name' => $customer->name,
                'requester_email' => EmailAddress::normalize($customer->email),
            ]);

            $message = Message::query()->create([
                'ticket_id' => $ticket->id,
                'customer_id' => $customer->id,
                'user_id' => null,
                'body' => trim($body),
                'is_internal' => false,
            ]);

            $this->storeMessageAttachments->execute($message, $attachments);

            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::Created,
                actor: $customer,
                payload: [
                    'message_id' => $message->id,
                    'attachments_count' => count($attachments),
                ],
            );

            TicketCreated::dispatch($ticket);

            return $ticket;
        });
    }
}
