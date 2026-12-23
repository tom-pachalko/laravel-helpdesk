<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AddStaffMessage
{
    public function __construct(private readonly TransitionTicketStatus $transitionTicketStatus) {}

    public function execute(
        User $staff,
        Ticket $ticket,
        string $body,
        bool $isInternal,
        ?TicketStatus $nextStatus = null,
    ): Message {
        if ($isInternal && $nextStatus !== null) {
            throw new InvalidArgumentException('Internal notes cannot transition ticket status.');
        }

        return DB::transaction(function () use ($staff, $ticket, $body, $isInternal, $nextStatus): Message {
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

            return $message;
        });
    }
}
