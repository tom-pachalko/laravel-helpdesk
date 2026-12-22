<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Livewire\Guest\SubmitTicketForm;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('renders the guest ticket submission form on the home page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Submit a support ticket')
        ->assertSeeLivewire(SubmitTicketForm::class);
});

it('validates fields without consuming the ticket submission rate limit', function () {
    foreach (range(1, 6) as $attempt) {
        Livewire::test(SubmitTicketForm::class)
            ->set('requesterName', '')
            ->set('requesterEmail', 'not-an-email')
            ->set('subject', '')
            ->set('body', '')
            ->call('submit')
            ->assertHasErrors([
                'requesterName' => 'required',
                'requesterEmail' => 'email',
                'subject' => 'required',
                'body' => 'required',
            ]);
    }

    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Valid Guest')
        ->set('requesterEmail', 'valid@example.com')
        ->set('subject', 'Need help')
        ->set('body', 'My issue details.')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Ticket::query()->count())->toBe(1);
});

it('creates a guest ticket with null customer_id and redirects to its signed tracking URL', function () {
    Customer::factory()->create(['email' => 'existing@example.com']);

    $component = Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Guest Submitter')
        ->set('requesterEmail', 'EXISTING@Example.com')
        ->set('subject', 'Cannot access invoice')
        ->set('body', 'Please help me find my March invoice.')
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = Ticket::query()->sole();
    $expectedSignedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    $component->assertRedirect($expectedSignedUrl);

    expect($ticket->customer_id)->toBeNull()
        ->and($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->priority)->toBe(TicketPriority::Medium)
        ->and($ticket->requester_email)->toBe('existing@example.com')
        ->and(session('created_tracking_token'))->toBe($ticket->tracking_token);

    $this->withSession(['created_tracking_token' => $ticket->tracking_token])
        ->get($expectedSignedUrl)
        ->assertOk()
        ->assertSee('Cannot access invoice')
        ->assertSee($ticket->tracking_token);
});

it('throttles after five created guest tickets per minute from the same IP and recovers after decay', function () {
    foreach (range(1, 5) as $attempt) {
        Livewire::test(SubmitTicketForm::class)
            ->set('requesterName', "Guest {$attempt}")
            ->set('requesterEmail', "guest{$attempt}@example.com")
            ->set('subject', "Issue {$attempt}")
            ->set('body', 'Details')
            ->call('submit')
            ->assertHasNoErrors();
    }

    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Guest 6')
        ->set('requesterEmail', 'guest6@example.com')
        ->set('subject', 'Issue 6')
        ->set('body', 'Details')
        ->call('submit')
        ->assertHasErrors(['requesterEmail'])
        ->assertSee('Too many ticket submissions.');

    expect(Ticket::query()->count())->toBe(5);

    $this->travel(61)->seconds();

    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Guest 6')
        ->set('requesterEmail', 'guest6@example.com')
        ->set('subject', 'Issue 6')
        ->set('body', 'Details')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Ticket::query()->count())->toBe(6);
});
