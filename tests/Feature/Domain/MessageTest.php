<?php

use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;

it('belongs to a ticket and optional customer or staff author', function () {
    $ticket = Ticket::factory()->create();
    $customer = Customer::factory()->create();
    $agent = User::factory()->agent()->create();

    $fromCustomer = Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => $customer->id,
        'user_id' => null,
        'body' => 'Help please',
    ]);

    $fromAgent = Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => $agent->id,
        'body' => 'Looking into it',
        'is_internal' => true,
    ]);

    $ticket->load(['messages.customer', 'messages.user']);

    expect($ticket->messages)->toHaveCount(2)
        ->and($fromCustomer->customer->is($customer))->toBeTrue()
        ->and($fromAgent->user->is($agent))->toBeTrue()
        ->and($fromAgent->is_internal)->toBeTrue();
});
