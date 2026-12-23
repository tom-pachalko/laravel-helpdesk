<?php

use App\Livewire\Guest\TrackTicketLookupForm;
use App\Livewire\Portal\ClaimTicketForm;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('claims an unclaimed guest ticket from /portal, inherits company_id, clears the token, and retires public tracking', function () {
    $company = Company::factory()->create();
    $customer = Customer::factory()->create([
        'company_id' => $company->id,
        'email' => 'alice@example.com',
    ]);
    $ticket = Ticket::factory()->create([
        'company_id' => null,
        'customer_id' => null,
        'subject' => 'Guest VPN setup help',
        'requester_email' => 'ALICE@Example.com',
    ]);
    $oldToken = $ticket->tracking_token;
    $oldSignedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $oldToken]);

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', "  {$oldToken}  ")
        ->call('claim')
        ->assertHasNoErrors()
        ->assertRedirect(route('portal.tickets.show', $ticket));

    $claimed = $ticket->fresh();
    expect($claimed->customer_id)->toBe($customer->id)
        ->and($claimed->company_id)->toBe($company->id)
        ->and($claimed->tracking_token)->toBeNull();

    $this->get($oldSignedUrl)->assertNotFound();

    $this->actingAs($customer, 'customer')
        ->get($oldSignedUrl)
        ->assertNotFound();

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'alice@example.com')
        ->set('trackingToken', $oldToken)
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No ticket found matching that email address and tracking code.');
});

it('shows one-click claim on guest tracking page only to a signed-in verified customer with matching email', function () {
    $owner = Customer::factory()->create(['email' => 'match@example.com']);
    $stranger = Customer::factory()->create(['email' => 'stranger@example.com']);
    $ticket = Ticket::factory()->create([
        'customer_id' => null,
        'subject' => 'Pre-account billing issue',
        'requester_email' => 'match@example.com',
    ]);
    Message::factory()->create(['ticket_id' => $ticket->id, 'body' => 'Initial guest question.']);

    $signedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    $this->actingAs($stranger, 'customer')
        ->get($signedUrl)
        ->assertOk()
        ->assertDontSee('Claim ticket to my account');

    $this->actingAs($stranger, 'customer')
        ->post(route('portal.tickets.claim'), ['tracking_token' => $ticket->tracking_token])
        ->assertForbidden();

    $this->actingAs($owner, 'customer')
        ->get($signedUrl)
        ->assertOk()
        ->assertSee('Claim ticket to my account');

    $this->actingAs($owner, 'customer')
        ->post(route('portal.tickets.claim'), ['tracking_token' => $ticket->tracking_token])
        ->assertRedirect(route('portal.tickets.show', $ticket));

    expect($ticket->fresh()->customer_id)->toBe($owner->id);
});

it('returns a generic error for wrong-email or unknown tokens and throttles after five failed claims without reset bypass', function () {
    $customer = Customer::factory()->create(['email' => 'me@example.com']);
    $otherGuestTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'other@example.com']);
    $ownGuestTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'me@example.com']);

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', $otherGuestTicket->tracking_token)
        ->call('claim')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No unclaimed guest ticket matching your account email was found for that tracking code.');

    foreach (range(1, 3) as $attempt) {
        Livewire::actingAs($customer, 'customer')
            ->test(ClaimTicketForm::class)
            ->set('trackingToken', "00000000-0000-0000-0000-00000000000{$attempt}")
            ->call('claim')
            ->assertHasErrors(['trackingToken']);
    }

    // Valid claim must not clear failure counter
    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', $ownGuestTicket->tracking_token)
        ->call('claim')
        ->assertHasNoErrors();

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', '00000000-0000-0000-0000-000000000099')
        ->call('claim')
        ->assertHasErrors(['trackingToken']);

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', '00000000-0000-0000-0000-000000000100')
        ->call('claim')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('Too many claim attempts.');
});
