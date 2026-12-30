<?php

namespace App\Actions\Tickets;

use App\Contracts\Attachments\StoresMessageAttachments;
use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\StatusTransitionSource;
use App\Enums\TicketEventType;
use App\Enums\TicketStatus;
use App\Events\StaffRepliedToTicket;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AddStaffMessage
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
        User $staff,
        Ticket $ticket,
        string $body,
        bool $isInternal,
        ?TicketStatus $nextStatus = null,
        array $attachments = [],
    ): Message {
        if ($isInternal && $nextStatus !== null) {
            throw new InvalidArgumentException('Internal notes cannot transition ticket status.');
        }

        return DB::transaction(function () use ($staff, $ticket, $body, $isInternal, $nextStatus, $attachments): Message {
            $message = Message::query()->create([
                'ticket_id' => $ticket->id,
                'user_id' => $staff->id,
                'customer_id' => null,
                'body' => trim($body),
                'is_internal' => $isInternal,
            ]);

            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: $isInternal ? TicketEventType::InternalNoteAdded : TicketEventType::StaffReplied,
                actor: $staff,
                payload: [
                    'message_id' => $message->id,
                    'attachments_count' => count($attachments),
                ],
            );

            $previousStatus = $ticket->status;

            if (! $isInternal && $nextStatus !== null && $nextStatus !== $ticket->status) {
                $this->transitionTicketStatus->execute(
                    ticket: $ticket,
                    to: $nextStatus,
                    actor: $staff,
                    source: StatusTransitionSource::StaffReply,
                );
            } else {
                $ticket->touch();
            }

            $this->storeMessageAttachments->execute($message, $attachments);

            if (! $isInternal) {
                $updatedTicket = $ticket->refresh();

                StaffRepliedToTicket::dispatch(
                    $updatedTicket,
                    $message,
                    $staff,
                    $previousStatus,
                    $updatedTicket->status,
                );
            }

            return $message;
        });
    }
}
