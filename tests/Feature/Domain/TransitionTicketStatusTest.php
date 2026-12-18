<?php

use App\Actions\Tickets\TransitionTicketStatus;
use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketStatusTransition;
use App\Models\Ticket;
use App\Models\TicketEvent;

it('allows open to in_progress', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

    $updated = app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::InProgress);

    expect($updated->status)->toBe(TicketStatus::InProgress);
});

it('allows reopen closed to open', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Closed]);

    $updated = app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::Open);

    expect($updated->status)->toBe(TicketStatus::Open);
});

it('rejects illegal transitions', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

    app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::Resolved);
})->throws(InvalidTicketStatusTransition::class);

it('does not write ticket events yet', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

    app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::InProgress);

    expect(TicketEvent::query()->count())->toBe(0);
});
