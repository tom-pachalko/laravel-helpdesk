<?php

namespace App\Actions\Tickets;

use App\Enums\TicketPriority;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class UpdateTicketPriority
{
    public function execute(Ticket $ticket, TicketPriority $priority): Ticket
    {
        return DB::transaction(function () use ($ticket, $priority): Ticket {
            $ticket->update([
                'priority' => $priority,
            ]);

            return $ticket->refresh();
        });
    }
}
