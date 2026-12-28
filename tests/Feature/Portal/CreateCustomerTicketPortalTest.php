<?php

use App\Livewire\Portal\CreateTicketForm;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use Livewire\Livewire;

it('renders the new ticket page for verified customers and redirects unverified customers', function () {
    $verified = Customer::factory()->create();
    $unverified = Customer::factory()->unverified()->create();

    $this->actingAs($unverified, 'customer')
        ->get('/portal/tickets/create')
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($verified, 'customer')
        ->get('/portal/tickets/create')
        ->assertOk()
        ->assertSee('Create a new ticket')
        ->assertSeeLivewire(CreateTicketForm::class);
});

it('creates a ticket inheriting customer company_id, redirects to thread view, and throttles after five creations', function () {
    $company = Company::factory()->create();
    $customer = Customer::factory()->create(['company_id' => $company->id]);

    Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', '   ')
        ->set('body', '')
        ->call('submit')
        ->assertHasErrors(['subject' => 'required', 'body' => 'required']);

    $component = Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', '  API webhook timeout  ')
        ->set('body', '  Requests time out after 30 seconds.  ')
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = Ticket::query()->sole();

    $component->assertRedirect(route('portal.tickets.show', $ticket));
    expect($ticket->customer_id)->toBe($customer->id)
        ->and($ticket->resolvedCompanyId())->toBe($company->id)
        ->and($ticket->subject)->toBe('API webhook timeout');

    foreach (range(2, 5) as $attempt) {
        Livewire::actingAs($customer, 'customer')
            ->test(CreateTicketForm::class)
            ->set('subject', "Issue {$attempt}")
            ->set('body', 'Details')
            ->call('submit')
            ->assertHasNoErrors();
    }

    Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', 'Issue 6')
        ->set('body', 'Details')
        ->call('submit')
        ->assertHasErrors(['subject'])
        ->assertSee('Too many ticket submissions.');
});
