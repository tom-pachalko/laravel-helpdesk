<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;

it('casts status and priority', function () {
    $ticket = Ticket::factory()->create([
        'status' => TicketStatus::Open,
        'priority' => TicketPriority::High,
    ]);

    expect($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->priority)->toBe(TicketPriority::High)
        ->and($ticket->tracking_token)->not->toBeEmpty();
});

it('filters open and closed scopes', function () {
    Ticket::factory()->create(['status' => TicketStatus::Open]);
    Ticket::factory()->create(['status' => TicketStatus::InProgress]);
    Ticket::factory()->create(['status' => TicketStatus::Closed]);
    Ticket::factory()->create(['status' => TicketStatus::Resolved]);

    expect(Ticket::query()->open()->count())->toBe(2)
        ->and(Ticket::query()->closed()->count())->toBe(2);
});
