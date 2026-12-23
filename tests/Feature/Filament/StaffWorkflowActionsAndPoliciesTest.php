<?php

use App\Actions\Customers\AssignCustomerCompany;
use App\Actions\Staff\SyncAgentCompanies;
use App\Actions\Staff\SyncCompanyAgents;
use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\TransitionTicketStatus;
use App\Actions\Tickets\UpdateTicketPriority;
use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;

it('posts public staff replies with optional legal status transition and prevents internal notes from transitioning status', function () {
    $agent = User::factory()->agent()->create();
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

    expect(app(TransitionTicketStatus::class)->allowedTargetsFor(TicketStatus::Open))
        ->toBe([TicketStatus::InProgress, TicketStatus::Closed]);

    $reply = app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket,
        body: '  Investigating your issue now.  ',
        isInternal: false,
        nextStatus: TicketStatus::InProgress,
    );

    expect($reply->user_id)->toBe($agent->id)
        ->and($reply->customer_id)->toBeNull()
        ->and($reply->is_internal)->toBeFalse()
        ->and($reply->body)->toBe('Investigating your issue now.')
        ->and($ticket->fresh()->status)->toBe(TicketStatus::InProgress);

    $note = app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket->fresh(),
        body: 'Checked gateway metrics.',
        isInternal: true,
        nextStatus: null,
    );

    expect($note->is_internal)->toBeTrue()
        ->and($ticket->fresh()->status)->toBe(TicketStatus::InProgress);

    expect(fn () => app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket->fresh(),
        body: 'Illegal combo',
        isInternal: true,
        nextStatus: TicketStatus::Resolved,
    ))->toThrow(InvalidArgumentException::class);
});

it('validates assignee eligibility, updates priority, and clears incompatible assignees across customer, company, and staff changes', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $admin = User::factory()->admin()->create();
    $demotableAdmin = User::factory()->admin()->create();
    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);
    $agentB = User::factory()->agent()->create();
    $agentB->companies()->attach($companyB);
    $inactiveAgentA = User::factory()->agent()->inactive()->create();
    $inactiveAgentA->companies()->attach($companyA);

    $customer = Customer::factory()->create(['company_id' => $companyA->id]);
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);

    $assign = app(AssignTicket::class);

    expect(fn () => $assign->execute($ticket, $agentB))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $assign->execute($ticket, $inactiveAgentA))->toThrow(InvalidArgumentException::class);

    $assign->execute($ticket, $agentA);
    app(UpdateTicketPriority::class)->execute($ticket, TicketPriority::High);

    expect($ticket->fresh()->assignee_id)->toBe($agentA->id)
        ->and($ticket->fresh()->priority)->toBe(TicketPriority::High);

    // Changing customer to Company B clears Agent A
    app(AssignCustomerCompany::class)->execute($customer, $companyB);
    expect($ticket->fresh()->assignee_id)->toBeNull();

    // Assign Agent B on Company B, then detach Agent B via SyncCompanyAgents -> clears Agent B
    $assign->execute($ticket->fresh(), $agentB);
    app(SyncCompanyAgents::class)->execute($companyB, []);
    expect($ticket->fresh()->assignee_id)->toBeNull();

    // Re-attach Agent B, assign, then deactivate Agent B via SyncAgentCompanies -> clears Agent B
    app(SyncAgentCompanies::class)->execute($agentB, [$companyB->id]);
    $assign->execute($ticket->fresh(), $agentB->fresh());
    $agentB->update(['is_active' => false]);
    app(SyncAgentCompanies::class)->execute($agentB->fresh(), [$companyB->id]);
    expect($ticket->fresh()->assignee_id)->toBeNull();

    // Demoting an Admin to Agent without Company B clears assignee_id
    $assign->execute($ticket->fresh(), $demotableAdmin);
    $demotableAdmin->update(['role' => Role::Agent]);
    app(SyncAgentCompanies::class)->execute($demotableAdmin->fresh(), [$companyA->id]);
    expect($ticket->fresh()->assignee_id)->toBeNull();

    // Active Admin assignee survives customer company change
    $assign->execute($ticket->fresh(), $admin);
    app(AssignCustomerCompany::class)->execute($customer->fresh(), $companyA);
    expect($ticket->fresh()->assignee_id)->toBe($admin->id);
});

it('enforces CustomerPolicy, CompanyPolicy, and message-safe UserPolicy rules', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $admin = User::factory()->admin()->create();
    $inactiveAdmin = User::factory()->admin()->inactive()->create();
    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);
    $freshStaff = User::factory()->agent()->create();
    $authorStaff = User::factory()->agent()->create();

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);
    $unassignedCustomer = Customer::factory()->create(['company_id' => null]);

    $ticket = Ticket::factory()->create(['customer_id' => $customerA->id]);
    Message::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $authorStaff->id]);

    expect($agentA->can('viewAny', Customer::class))->toBeTrue()
        ->and($agentA->can('view', $customerA))->toBeTrue()
        ->and($agentA->can('view', $customerB))->toBeFalse()
        ->and($agentA->can('view', $unassignedCustomer))->toBeFalse()
        ->and($agentA->can('assignCompany', $customerA))->toBeFalse()
        ->and($admin->can('assignCompany', $unassignedCustomer))->toBeTrue()
        ->and($inactiveAdmin->can('assignCompany', $unassignedCustomer))->toBeFalse()
        ->and($agentA->can('viewAny', Company::class))->toBeFalse()
        ->and($admin->can('create', Company::class))->toBeTrue()
        ->and($inactiveAdmin->can('create', Company::class))->toBeFalse()
        ->and($agentA->can('viewAny', User::class))->toBeFalse()
        ->and($admin->can('delete', $admin))->toBeFalse()
        ->and($admin->can('delete', $authorStaff))->toBeFalse()
        ->and($admin->can('delete', $freshStaff))->toBeTrue()
        ->and($inactiveAdmin->can('delete', $freshStaff))->toBeFalse();
});
