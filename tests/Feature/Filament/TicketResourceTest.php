<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Livewire\Livewire;

it('scopes ListTickets to the agents companies plus company-less tickets, supports filters and quick assignToMe, and forbids viewing another companys ticket', function () {
    $companyA = Company::factory()->create(['name' => 'Alpha Co']);
    $companyB = Company::factory()->create(['name' => 'Beta Co']);

    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);

    $ticketA = Ticket::factory()->create([
        'customer_id' => $customerA->id,
        'subject' => 'Alpha VPN issue',
        'status' => TicketStatus::Open,
        'priority' => TicketPriority::High,
    ]);
    $ticketB = Ticket::factory()->create([
        'customer_id' => $customerB->id,
        'subject' => 'Beta billing secret',
        'status' => TicketStatus::Open,
    ]);
    $closedGuestTicket = Ticket::factory()->create([
        'customer_id' => null,
        'subject' => 'Public guest inquiry',
        'status' => TicketStatus::Closed,
        'priority' => TicketPriority::Low,
    ]);

    $this->actingAs($agentA, 'web');

    Livewire::test(ListTickets::class)
        ->assertCanSeeTableRecords([$ticketA, $closedGuestTicket])
        ->assertCanNotSeeTableRecords([$ticketB])
        ->filterTable('lifecycle', 'open')
        ->assertCanSeeTableRecords([$ticketA])
        ->assertCanNotSeeTableRecords([$closedGuestTicket])
        ->resetTableFilters()
        ->callTableAction('assignToMe', $ticketA)
        ->assertHasNoTableActionErrors();

    expect($ticketA->fresh()->assignee_id)->toBe($agentA->id);

    $this->get("/admin/tickets/{$ticketB->id}")->assertForbidden();
    $this->get("/admin/tickets/{$ticketA->id}")->assertOk()->assertSee('Alpha Co');
    $this->get("/admin/tickets/{$closedGuestTicket->id}")->assertOk()->assertSee('Unassigned');

    $unassignedCustomer = Customer::factory()->create(['company_id' => null]);
    $unassignedCustomerTicket = Ticket::factory()->create(['customer_id' => $unassignedCustomer->id]);
    $this->get("/admin/tickets/{$unassignedCustomerTicket->id}")->assertOk()->assertSee('Unassigned');
});

it('executes header workflow actions for assignment, status transition, and priority on ViewTicket', function () {
    $company = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $colleague = User::factory()->agent()->create();
    $agent->companies()->attach($company);
    $colleague->companies()->attach($company);
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'status' => TicketStatus::Open,
        'priority' => TicketPriority::Medium,
    ]);

    $this->actingAs($agent, 'web');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('assignToMe')
        ->callAction('assign', ['assignee_id' => $colleague->id])
        ->callAction('changePriority', ['priority' => TicketPriority::High->value])
        ->callAction('changeStatus', ['status' => TicketStatus::InProgress->value])
        ->assertHasNoActionErrors();

    $fresh = $ticket->fresh();
    expect($fresh->assignee_id)->toBe($colleague->id)
        ->and($fresh->priority)->toBe(TicketPriority::High)
        ->and($fresh->status)->toBe(TicketStatus::InProgress);
});

it('renders public and internal messages and posts internal notes or status-transitioning public replies from ViewTicket', function () {
    $company = Company::factory()->create();
    $agent = User::factory()->agent()->create(['name' => 'Dana Agent']);
    $agent->companies()->attach($company);
    $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Evan Client']);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'status' => TicketStatus::Open,
        'subject' => 'API 502 errors',
    ]);

    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => $customer->id,
        'body' => 'Seeing 502s since 09:00.',
        'is_internal' => false,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'user_id' => $agent->id,
        'body' => 'Upstream node-3 restarted.',
        'is_internal' => true,
    ]);

    $this->actingAs($agent, 'web');

    // Internal note ignores any nextStatus and keeps ticket Open
    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->assertSee('Seeing 502s since 09:00.')
        ->assertSee('Upstream node-3 restarted.')
        ->assertSee('Internal note')
        ->set('data.mode', 'internal')
        ->set('data.body', '  Checking load balancer logs.  ')
        ->set('data.nextStatus', TicketStatus::InProgress->value)
        ->call('submitMessage')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open)
        ->and($ticket->messages()->where('is_internal', true)->count())->toBe(2);

    // Public reply transitions Open -> InProgress
    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->set('data.mode', 'public')
        ->set('data.body', '  We identified and fixed the upstream node.  ')
        ->set('data.nextStatus', TicketStatus::InProgress->value)
        ->call('submitMessage')
        ->assertHasNoFormErrors()
        ->assertSee('We identified and fixed the upstream node.');

    expect($ticket->fresh()->status)->toBe(TicketStatus::InProgress);
});

it('sorts ListTickets by priority severity order instead of alphabetical string order', function () {
    $admin = User::factory()->admin()->create();

    $medium = Ticket::factory()->create(['priority' => TicketPriority::Medium]);
    $high = Ticket::factory()->create(['priority' => TicketPriority::High]);
    $low = Ticket::factory()->create(['priority' => TicketPriority::Low]);

    $this->actingAs($admin, 'web');

    Livewire::test(ListTickets::class)
        ->sortTable('priority', 'asc')
        ->assertCanSeeTableRecords([$low, $medium, $high], inOrder: true)
        ->sortTable('priority', 'desc')
        ->assertCanSeeTableRecords([$high, $medium, $low], inOrder: true);
});
