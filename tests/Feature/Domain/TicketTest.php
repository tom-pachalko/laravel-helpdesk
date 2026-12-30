<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

it('casts status and integer-backed priority', function () {
    $ticket = Ticket::factory()->create([
        'status' => TicketStatus::Open,
        'priority' => TicketPriority::High,
    ]);

    expect($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->priority)->toBe(TicketPriority::High)
        ->and(TicketPriority::Low->value)->toBe(1)
        ->and(TicketPriority::Medium->value)->toBe(2)
        ->and(TicketPriority::High->value)->toBe(3)
        ->and((int) DB::table('tickets')->where('id', $ticket->id)->value('priority'))->toBe(3)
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
