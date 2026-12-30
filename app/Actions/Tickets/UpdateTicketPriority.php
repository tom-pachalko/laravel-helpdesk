<?php

namespace App\Actions\Tickets;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\TicketEventType;
use App\Enums\TicketPriority;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UpdateTicketPriority
{
    public function __construct(private readonly RecordsTicketEvents $recordTicketEvent) {}

    public function execute(Ticket $ticket, TicketPriority $priority, ?User $actor = null): Ticket
    {
        if ($ticket->priority === $priority) {
            return $ticket;
        }

        return DB::transaction(function () use ($ticket, $priority, $actor): Ticket {
            $from = $ticket->priority;

            $ticket->update([
                'priority' => $priority,
            ]);

            $this->recordTicketEvent->execute(
                ticket: $ticket,
                type: TicketEventType::PriorityChanged,
                actor: $actor,
                payload: [
                    'from' => $from->value,
                    'to' => $priority->value,
                ],
            );

            return $ticket->refresh();
        });
    }
}
