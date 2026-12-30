<?php

namespace App\Actions\Tickets;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\TicketEventType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Events\TicketCreated;
use App\Models\Message;
use App\Models\Ticket;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateGuestTicket
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    public function execute(
        string $requesterName,
        string $requesterEmail,
        string $subject,
        string $body,
    ): Ticket {
        return DB::transaction(function () use ($requesterName, $requesterEmail, $subject, $body): Ticket {
            $ticket = Ticket::query()->create([
                'customer_id' => null,
                'assignee_id' => null,
                'subject' => trim($subject),
                'status' => TicketStatus::Open,
                'priority' => TicketPriority::Medium,
                'requester_name' => trim($requesterName),
                'requester_email' => EmailAddress::normalize($requesterEmail),
                'tracking_token' => (string) Str::uuid(),
            ]);

            $message = Message::query()->create([
                'ticket_id' => $ticket->id,
                'customer_id' => null,
                'user_id' => null,
                'body' => trim($body),
                'is_internal' => false,
            ]);

            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::Created,
                payload: [
                    'actor_type' => 'guest',
                    'actor_name' => $ticket->requester_name,
                    'message_id' => $message->id,
                ],
            );

            TicketCreated::dispatch($ticket);

            return $ticket;
        });
    }
}
