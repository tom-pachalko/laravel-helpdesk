<?php

namespace App\Actions\Tickets;

use App\Actions\Attachments\StoreMessageAttachments;
use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AddStaffMessage
{
    public function __construct(
        private readonly TransitionTicketStatus $transitionTicketStatus,
        private readonly StoreMessageAttachments $storeMessageAttachments,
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

            if (! $isInternal && $nextStatus !== null && $nextStatus !== $ticket->status) {
                $this->transitionTicketStatus->execute($ticket, $nextStatus);
            } else {
                $ticket->touch();
            }

            $this->storeMessageAttachments->execute($message, $attachments);

            return $message;
        });
    }
}
