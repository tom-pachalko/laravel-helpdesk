<?php

use App\Enums\TicketStatus;
use App\Livewire\Portal\CustomerTicketsList;
use App\Livewire\Portal\TicketThread;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Livewire\Livewire;

it('lists only the signed-in customers tickets ordered by latest activity and filters by open and closed', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();

    $olderOpen = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Older open issue',
        'status' => TicketStatus::Open,
        'updated_at' => now()->subHours(2),
    ]);
    $newerWaiting = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Newer waiting issue',
        'status' => TicketStatus::WaitingCustomer,
        'updated_at' => now()->subMinutes(10),
    ]);
    $closedTicket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Closed archive issue',
        'status' => TicketStatus::Closed,
        'updated_at' => now()->subDay(),
    ]);
    Ticket::factory()->create([
        'customer_id' => $otherCustomer->id,
        'subject' => 'Other customers private ticket',
    ]);
    Ticket::factory()->create([
        'customer_id' => null,
        'subject' => 'Unclaimed guest ticket',
    ]);

    $this->actingAs($customer, 'customer')
        ->get('/portal')
        ->assertOk()
        ->assertSee($customer->email)
        ->assertSeeInOrder(['Newer waiting issue', 'Older open issue', 'Closed archive issue'])
        ->assertDontSee('Other customers private ticket')
        ->assertDontSee('Unclaimed guest ticket');

    Livewire::actingAs($customer, 'customer')
        ->test(CustomerTicketsList::class)
        ->call('setStatusFilter', 'open')
        ->assertSee($newerWaiting->subject)
        ->assertSee($olderOpen->subject)
        ->assertDontSee($closedTicket->subject)
        ->call('setStatusFilter', 'closed')
        ->assertSee($closedTicket->subject)
        ->assertDontSee($newerWaiting->subject);
});

it('forbids viewing or replying to another customers ticket or an unclaimed guest ticket', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $otherTicket = Ticket::factory()->create(['customer_id' => $otherCustomer->id]);
    $guestTicket = Ticket::factory()->create(['customer_id' => null]);

    $this->actingAs($customer, 'customer')
        ->get(route('portal.tickets.show', $otherTicket))
        ->assertForbidden();

    $this->actingAs($customer, 'customer')
        ->get(route('portal.tickets.show', $guestTicket))
        ->assertForbidden();

    Livewire::actingAs($customer, 'customer')
        ->test(TicketThread::class, ['ticket' => $otherTicket])
        ->assertForbidden();

    $unverified = Customer::factory()->unverified()->create();

    Livewire::actingAs($unverified, 'customer')
        ->test(CustomerTicketsList::class)
        ->assertForbidden();
});

it('renders public messages without internal notes, posts throttled replies, and transitions closed or waiting tickets', function () {
    $customer = Customer::factory()->create(['name' => 'Clara Client']);
    $agent = User::factory()->agent()->create(['name' => 'Sam Support']);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Export CSV broken',
        'status' => TicketStatus::Closed,
    ]);

    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'user_id' => $agent->id,
        'body' => 'Internal staff diagnosis.',
        'is_internal' => true,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'user_id' => $agent->id,
        'body' => 'Closing as resolved; reply anytime to reopen.',
        'is_internal' => false,
    ]);

    $this->actingAs($customer, 'customer')
        ->get(route('portal.tickets.show', $ticket))
        ->assertOk()
        ->assertSee('Export CSV broken')
        ->assertSee('Sam Support')
        ->assertSee('Closing as resolved; reply anytime to reopen.')
        ->assertDontSee('Internal staff diagnosis.');

    Livewire::actingAs($customer, 'customer')
        ->test(TicketThread::class, ['ticket' => $ticket])
        ->set('body', '   ')
        ->call('submitReply')
        ->assertHasErrors(['body' => 'required'])
        ->set('body', '  Still failing on Safari 18.  ')
        ->call('submitReply')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSee('Still failing on Safari 18.')
        ->assertSee('Open');

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open);

    foreach (range(1, 9) as $attempt) {
        Livewire::actingAs($customer, 'customer')
            ->test(TicketThread::class, ['ticket' => $ticket->fresh()])
            ->set('body', "Reply {$attempt}")
            ->call('submitReply')
            ->assertHasNoErrors();
    }

    Livewire::actingAs($customer, 'customer')
        ->test(TicketThread::class, ['ticket' => $ticket->fresh()])
        ->set('body', 'Reply 11 over limit')
        ->call('submitReply')
        ->assertHasErrors(['body'])
        ->assertSee('Too many replies.');
});
