<?php

use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\URL;

it('rejects unsigned or tampered tracking URLs with 403 even when the token does not exist', function () {
    $ticket = Ticket::factory()->create();

    $this->get("/tickets/track/{$ticket->tracking_token}")->assertForbidden();
    $this->get('/tickets/track/00000000-0000-0000-0000-000000000000')->assertForbidden();

    $signed = URL::signedRoute('tickets.track', ['trackingToken' => '00000000-0000-0000-0000-000000000000']);
    $this->get($signed.'tampered')->assertForbidden();
});

it('returns 404 when a valid signature references an unknown tracking token', function () {
    $signed = URL::signedRoute('tickets.track', ['trackingToken' => '00000000-0000-0000-0000-000000000000']);

    $this->get($signed)->assertNotFound();
});

it('returns 404 for a customer-owned ticket even when its tracking token is known', function () {
    $customer = Customer::factory()->create();
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id, 'subject' => 'Owned ticket subject']);

    $this->get(URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]))
        ->assertNotFound()
        ->assertDontSee('Owned ticket subject');
});

it('renders public messages with eager-loaded authors and hides internal notes on unclaimed guest tickets', function () {
    $customer = Customer::factory()->create(['name' => 'Alice Customer']);
    $agent = User::factory()->agent()->create(['name' => 'Bob Support']);
    $ticket = Ticket::factory()->create([
        'customer_id' => null,
        'subject' => 'VPN connection drops',
        'status' => TicketStatus::WaitingCustomer,
        'requester_name' => 'Alice Guest',
        'requester_email' => $customer->email,
    ]);

    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => null,
        'body' => 'Initial guest report before linking.',
        'is_internal' => false,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => $agent->id,
        'body' => 'Internal triage note: check gateway logs.',
        'is_internal' => true,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => $agent->id,
        'body' => 'Which OS version are you running?',
        'is_internal' => false,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => $customer->id,
        'user_id' => null,
        'body' => 'Running Ubuntu 24.04 LTS.',
        'is_internal' => false,
    ]);

    $signedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    $this->withSession(['created_tracking_token' => $ticket->tracking_token])
        ->get($signedUrl)
        ->assertOk()
        ->assertSee('VPN connection drops')
        ->assertSee('Waiting on Customer')
        ->assertSee($ticket->tracking_token)
        ->assertSee('Initial guest report before linking.')
        ->assertSee('Alice Guest')
        ->assertSee('Bob Support')
        ->assertSee('Which OS version are you running?')
        ->assertSee('Alice Customer')
        ->assertSee('Running Ubuntu 24.04 LTS.')
        ->assertDontSee('Internal triage note: check gateway logs.')
        ->assertSee('Log in');
});
