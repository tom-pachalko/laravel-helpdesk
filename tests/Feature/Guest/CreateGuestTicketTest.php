<?php

use App\Actions\Tickets\CreateGuestTicket;
use App\Enums\TicketEventType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\TicketEvent;
use Illuminate\Support\Str;

it('creates an open medium-priority company-less guest ticket with initial public message and normalized email', function () {
    $ticket = app(CreateGuestTicket::class)->execute(
        requesterName: '  Jane Guest  ',
        requesterEmail: '  JANE.GUEST@Example.com ',
        subject: '  Billing invoice question  ',
        body: '  Could you clarify VAT on my receipt?  ',
    );

    expect($ticket->resolvedCompanyId())->toBeNull()
        ->and($ticket->customer_id)->toBeNull()
        ->and($ticket->assignee_id)->toBeNull()
        ->and($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->status->label())->toBe('Open')
        ->and($ticket->priority)->toBe(TicketPriority::Medium)
        ->and($ticket->requester_name)->toBe('Jane Guest')
        ->and($ticket->requester_email)->toBe('jane.guest@example.com')
        ->and($ticket->subject)->toBe('Billing invoice question')
        ->and(Str::isUuid($ticket->tracking_token))->toBeTrue();

    $messages = $ticket->messages()->get();

    expect($messages)->toHaveCount(1)
        ->and($messages->first()->body)->toBe('Could you clarify VAT on my receipt?')
        ->and($messages->first()->is_internal)->toBeFalse()
        ->and($messages->first()->customer_id)->toBeNull()
        ->and($messages->first()->user_id)->toBeNull();

    $event = TicketEvent::query()->sole();

    expect($event->ticket_id)->toBe($ticket->id)
        ->and($event->type)->toBe(TicketEventType::Created)
        ->and($event->user_id)->toBeNull()
        ->and($event->payload['actor_type'])->toBe('guest')
        ->and($event->payload['actor_name'])->toBe('Jane Guest');
});

it('never auto-links a guest ticket to an existing verified customer with the same email', function () {
    Customer::factory()->create(['email' => 'alice@example.com']);

    $ticket = app(CreateGuestTicket::class)->execute(
        requesterName: 'Someone Else',
        requesterEmail: 'ALICE@example.com',
        subject: 'Spoof attempt',
        body: 'Trying to look like verified Alice.',
    );

    expect($ticket->customer_id)->toBeNull()
        ->and($ticket->requester_email)->toBe('alice@example.com');
});
