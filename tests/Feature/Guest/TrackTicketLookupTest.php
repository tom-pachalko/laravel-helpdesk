<?php

use App\Livewire\Guest\TrackTicketLookupForm;
use App\Models\Ticket;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('renders the ticket tracking lookup page and redirects to a signed tracking URL on case-insensitive match', function () {
    $ticket = Ticket::factory()->create([
        'subject' => 'Printer offline on floor 2',
        'requester_email' => 'MixedCase.User@Example.com',
    ]);

    $this->get('/tickets/track')
        ->assertOk()
        ->assertSee('Track your ticket')
        ->assertSeeLivewire(TrackTicketLookupForm::class);

    $expectedSignedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', '  mixedcase.user@example.com  ')
        ->set('trackingToken', "  {$ticket->tracking_token}  ")
        ->call('lookup')
        ->assertHasNoErrors()
        ->assertRedirect($expectedSignedUrl);

    $this->get($expectedSignedUrl)
        ->assertOk()
        ->assertSee('Printer offline on floor 2');
});

it('returns an identical generic error for email or token mismatches and throttles after five failed lookups', function () {
    $ticket = Ticket::factory()->create([
        'requester_email' => 'owner@example.com',
    ]);

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'wrong@example.com')
        ->set('trackingToken', $ticket->tracking_token)
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No ticket found matching that email address and tracking code.');

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'owner@example.com')
        ->set('trackingToken', '00000000-0000-0000-0000-000000000000')
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No ticket found matching that email address and tracking code.');

    foreach (range(1, 2) as $attempt) {
        Livewire::test(TrackTicketLookupForm::class)
            ->set('requesterEmail', "miss{$attempt}@example.com")
            ->set('trackingToken', '00000000-0000-0000-0000-000000000000')
            ->call('lookup')
            ->assertHasErrors(['trackingToken']);
    }

    // A valid self-lookup must not reset the IP failure counter
    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'owner@example.com')
        ->set('trackingToken', $ticket->tracking_token)
        ->call('lookup')
        ->assertHasNoErrors();

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'miss3@example.com')
        ->set('trackingToken', '00000000-0000-0000-0000-000000000000')
        ->call('lookup')
        ->assertHasErrors(['trackingToken']);

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'owner@example.com')
        ->set('trackingToken', $ticket->tracking_token)
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('Too many lookup attempts.')
        ->assertNoRedirect();

    $this->travel(61)->seconds();

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'owner@example.com')
        ->set('trackingToken', $ticket->tracking_token)
        ->call('lookup')
        ->assertHasNoErrors();
});
