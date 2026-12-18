<?php

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

it('stores ticket event rows', function () {
    $ticket = Ticket::factory()->create();
    $actor = User::factory()->agent()->create();

    $event = TicketEvent::query()->create([
        'ticket_id' => $ticket->id,
        'user_id' => $actor->id,
        'type' => 'status_changed',
        'payload' => ['from' => 'open', 'to' => 'in_progress'],
    ]);

    $ticket->load('events');

    expect($ticket->events)->toHaveCount(1)
        ->and($event->payload['to'])->toBe('in_progress');
});
