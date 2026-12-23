<?php

use App\Actions\Tickets\ClaimGuestTicket;
use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

it('derives ticket company strictly through customer and exposes company tickets via hasManyThrough', function () {
    expect(Schema::hasColumn('tickets', 'company_id'))->toBeFalse()
        ->and(Schema::hasColumn('users', 'is_active'))->toBeTrue()
        ->and(TicketPriority::High->label())->toBe('High')
        ->and(Role::Admin->label())->toBe('Admin');

    $company = Company::factory()->create();
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $guestTicket = Ticket::factory()->create(['customer_id' => null]);

    $freshTicket = Ticket::query()->findOrFail($ticket->id);

    expect($freshTicket->resolvedCompanyId())->toBe($company->id)
        ->and($guestTicket->resolvedCompanyId())->toBeNull()
        ->and($company->tickets()->pluck('tickets.id')->all())->toBe([$ticket->id]);
});

it('scopes customers and eligible assignees by company and active status and blocks inactive staff in TicketPolicy and Gate', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $activeAdmin = User::factory()->admin()->create();
    $inactiveAdmin = User::factory()->admin()->inactive()->create();
    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);
    $inactiveAgentA = User::factory()->agent()->inactive()->create();
    $inactiveAgentA->companies()->attach($companyA);
    $agentB = User::factory()->agent()->create();
    $agentB->companies()->attach($companyB);

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    Customer::factory()->create(['company_id' => $companyB->id]);
    Customer::factory()->create(['company_id' => null]);

    $ticketA = Ticket::factory()->create(['customer_id' => $customerA->id]);

    expect(Customer::query()->visibleTo($activeAdmin)->count())->toBe(3)
        ->and(Customer::query()->visibleTo($agentA)->pluck('id')->all())->toBe([$customerA->id])
        ->and(User::query()->eligibleAssigneesFor($companyA->id)->pluck('id')->all())
        ->toEqualCanonicalizing([$activeAdmin->id, $agentA->id])
        ->and(User::query()->eligibleAssigneesFor(null)->pluck('id')->all())
        ->toEqualCanonicalizing([$activeAdmin->id, $agentA->id, $agentB->id])
        ->and($inactiveAdmin->can('view', $ticketA))->toBeFalse()
        ->and($inactiveAgentA->can('view', $ticketA))->toBeFalse()
        ->and($activeAdmin->can('update', $ticketA))->toBeFalse()
        ->and($activeAdmin->can('delete', $ticketA))->toBeFalse()
        ->and(Gate::forUser($inactiveAdmin)->allows('manage-staff'))->toBeFalse();
});

it('clears incompatible agent assignee when a company customer claims a guest ticket while keeping admin assignee', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $agentB = User::factory()->agent()->create();
    $agentB->companies()->attach($companyB);
    $admin = User::factory()->admin()->create();

    $customerA = Customer::factory()->create([
        'company_id' => $companyA->id,
        'email' => 'buyer@companya.test',
    ]);

    $guestAssignedToAgentB = Ticket::factory()->create([
        'customer_id' => null,
        'assignee_id' => $agentB->id,
        'requester_email' => 'buyer@companya.test',
    ]);
    $guestAssignedToAdmin = Ticket::factory()->create([
        'customer_id' => null,
        'assignee_id' => $admin->id,
        'requester_email' => 'buyer@companya.test',
    ]);

    $claimedFromAgentB = app(ClaimGuestTicket::class)->execute($customerA, $guestAssignedToAgentB->tracking_token);
    $claimedFromAdmin = app(ClaimGuestTicket::class)->execute($customerA, $guestAssignedToAdmin->tracking_token);

    expect($claimedFromAgentB->assignee_id)->toBeNull()
        ->and($claimedFromAgentB->resolvedCompanyId())->toBe($companyA->id)
        ->and($claimedFromAdmin->assignee_id)->toBe($admin->id);
});
