<?php

namespace App\Contracts\Tickets;

use App\Enums\TicketEventType;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

interface RecordsTicketEvents
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function execute(
        Ticket $ticket,
        TicketEventType $type,
        User|Customer|null $actor = null,
        array $payload = [],
    ): TicketEvent;
}
