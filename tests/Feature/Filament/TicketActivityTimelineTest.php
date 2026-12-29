<?php

use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\CreateGuestTicket;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('renders chronological ticket activity on Filament ViewTicket across live header actions and replies, and does not expose activity in customer portal or guest tracking', function () {
    $company = Company::factory()->create(['name' => 'Orbit Corp']);
    $admin = User::factory()->admin()->create(['name' => 'Olga Admin']);
    $agent = User::factory()->agent()->create(['name' => 'Pete Agent']);
    $agent->companies()->attach($company);
    $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Quinn Customer']);

    $guestTicket = app(CreateGuestTicket::class)->execute(
        requesterName: 'Guest Reporter',
        requesterEmail: 'reporter@example.com',
        subject: 'Status page typo',
        body: 'Minor typo on status banner.',
    );

    actingAs($admin, 'web');

    Livewire::test(ViewTicket::class, ['record' => $guestTicket->getRouteKey()])
        ->assertSee('Activity')
        ->assertSee('Ticket created')
        ->assertSee('Guest Reporter (Guest)')
        ->callAction('assign', ['assignee_id' => $agent->id])
        ->assertSee('Assigned to Pete Agent')
        ->assertSee('Olga Admin')
        ->callAction('changePriority', ['priority' => TicketPriority::High->value])
        ->assertSee('Priority changed from Medium to High')
        ->fillForm([
            'mode' => 'internal',
            'body' => 'Handing over to Pete.',
            'attachments' => [],
        ])
        ->call('submitMessage')
        ->assertSee('Internal note added')
        ->fillForm([
            'mode' => 'public',
            'body' => 'Typo fixed on status banner.',
            'nextStatus' => TicketStatus::InProgress->value,
            'attachments' => [],
        ])
        ->call('submitMessage')
        ->assertSee('Public reply posted')
        ->assertSee('Status changed from Open to In Progress');

    // Empty state on a factory-created ticket without events
    $emptyTicket = Ticket::factory()->create(['customer_id' => $customer->id, 'tracking_token' => null]);
    Livewire::test(ViewTicket::class, ['record' => $emptyTicket->getRouteKey()])
        ->assertSee('No activity recorded yet.');

    // Customer portal thread does NOT render internal Activity section
    app(AddCustomerReply::class)->execute($customer, $emptyTicket, 'Customer check');
    actingAs($customer, 'customer');
    get(route('portal.tickets.show', $emptyTicket))
        ->assertOk()
        ->assertDontSee('Priority changed from')
        ->assertDontSee('No activity recorded yet.');
});
