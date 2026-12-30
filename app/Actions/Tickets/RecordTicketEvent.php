<?php

namespace App\Actions\Tickets;

use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\TicketEventType;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

class RecordTicketEvent implements RecordsTicketEvents
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function execute(
        Ticket $ticket,
        TicketEventType $type,
        User|Customer|null $actor = null,
        array $payload = [],
    ): TicketEvent {
        return TicketEvent::query()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $actor instanceof User ? $actor->id : null,
            'type' => $type,
            'payload' => $this->normalizePayload($actor, $payload),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePayload(User|Customer|null $actor, array $payload): array
    {
        if ($actor instanceof User) {
            return [
                ...$payload,
                'actor_type' => 'staff',
                'actor_name' => $actor->name,
            ];
        }

        if ($actor instanceof Customer) {
            return [
                ...$payload,
                'actor_type' => 'customer',
                'actor_name' => $actor->name,
                'customer_id' => $actor->id,
            ];
        }

        if (! isset($payload['actor_type'])) {
            $payload['actor_type'] = 'system';
            $payload['actor_name'] = 'System';
        }

        return $payload;
    }
}
