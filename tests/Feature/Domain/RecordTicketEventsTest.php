<?php

use App\Actions\Customers\AssignCustomerCompany;
use App\Actions\Staff\SyncAgentCompanies;
use App\Actions\Staff\SyncCompanyAgents;
use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Actions\Tickets\CreateGuestTicket;
use App\Actions\Tickets\UpdateTicketPriority;
use App\Enums\TicketEventType;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketStatusTransition;
use App\Models\Company;
use App\Models\Customer;
use App\Models\TicketEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('records chronological audit events across guest creation, claim with incompatible assignee clearing, replies, notes, priority, assignment, and skips no-ops', function () {
    Storage::fake('local');

    $companyA = Company::factory()->create(['name' => 'Alpha']);
    $companyB = Company::factory()->create(['name' => 'Beta']);
    $admin = User::factory()->admin()->create(['name' => 'Alice Admin']);
    $agentA = User::factory()->agent()->create(['name' => 'Bob Agent']);
    $agentA->companies()->attach($companyA);
    $agentB = User::factory()->agent()->create(['name' => 'Cara Agent']);
    $agentB->companies()->attach($companyB);

    $customer = Customer::factory()->create([
        'company_id' => $companyA->id,
        'name' => 'Dana Customer',
        'email' => 'dana@example.com',
    ]);

    $ticket = app(CreateGuestTicket::class)->execute(
        requesterName: 'Dana Guest',
        requesterEmail: 'dana@example.com',
        subject: 'VPN access issue',
        body: 'Cannot connect to gateway.',
    );
    $token = (string) $ticket->tracking_token;

    // Assign to agentB while still company-less guest ticket, plus no-op repeat
    app(AssignTicket::class)->execute($ticket, $agentB, $admin);
    app(AssignTicket::class)->execute($ticket->fresh(), $agentB, $admin);

    // Claiming into companyA clears incompatible agentB and logs both claimed + assigned(to: null)
    $claimed = app(ClaimGuestTicket::class)->execute($customer, $token);
    expect($claimed)->not->toBeNull();

    // Assign to eligible agentA, change priority (plus no-op repeat), add internal note, add public reply with status transition, customer reply reopens
    app(AssignTicket::class)->execute($claimed, $agentA, $admin);
    app(UpdateTicketPriority::class)->execute($claimed->fresh(), TicketPriority::High, $agentA);
    app(UpdateTicketPriority::class)->execute($claimed->fresh(), TicketPriority::High, $agentA);

    app(AddStaffMessage::class)->execute(
        staff: $agentA,
        ticket: $claimed->fresh(),
        body: 'Checking firewall logs.',
        isInternal: true,
        attachments: [UploadedFile::fake()->createWithContent('fw.log', 'drop packet')],
    );

    app(AddStaffMessage::class)->execute(
        staff: $agentA,
        ticket: $claimed->fresh(),
        body: 'Please retry your VPN client now.',
        isInternal: false,
        nextStatus: TicketStatus::InProgress,
    );

    app(AddStaffMessage::class)->execute(
        staff: $agentA,
        ticket: $claimed->fresh(),
        body: 'Marking resolved.',
        isInternal: false,
        nextStatus: TicketStatus::Resolved,
    );

    app(AddCustomerReply::class)->execute(
        customer: $customer,
        ticket: $claimed->fresh(),
        body: 'Still timing out on port 443.',
    );

    $events = $claimed->events()->with('user')->orderBy('id')->get();

    expect($events->pluck('type')->all())->toBe([
        TicketEventType::Created,
        TicketEventType::Assigned,
        TicketEventType::Claimed,
        TicketEventType::Assigned,
        TicketEventType::Assigned,
        TicketEventType::PriorityChanged,
        TicketEventType::InternalNoteAdded,
        TicketEventType::StaffReplied,
        TicketEventType::StatusChanged,
        TicketEventType::StaffReplied,
        TicketEventType::StatusChanged,
        TicketEventType::CustomerReplied,
        TicketEventType::StatusChanged,
    ])
        ->and($events[0]->actorLabel())->toBe('Dana Guest (Guest)')
        ->and($events[0]->summary())->toBe('Ticket created')
        ->and($events[1]->user_id)->toBe($admin->id)
        ->and($events[1]->summary())->toContain('Cara Agent')
        ->and($events[2]->actorLabel())->toBe('Dana Customer (Customer)')
        ->and($events[3]->payload['to_assignee_id'])->toBeNull()
        ->and($events[3]->summary())->toContain('Unassigned')
        ->and($events[5]->summary())->toBe('Priority changed from Medium to High')
        ->and($events[6]->summary())->toContain('1 attachment')
        ->and($events[8]->payload['source'])->toBe('staff_reply')
        ->and($events[12]->actorLabel())->toBe('Dana Customer (Customer)')
        ->and($events[12]->payload['source'])->toBe('customer_reply');
});

it('rolls back ticket_events atomically on failed transactions and preserves actorLabel snapshot if a staff user is later deleted', function () {
    $customer = Customer::factory()->create(['name' => 'Eve Customer']);
    $deletableStaff = User::factory()->admin()->create(['name' => 'Temp Admin']);

    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'Portal bug', 'Details');
    app(UpdateTicketPriority::class)->execute($ticket, TicketPriority::High, $deletableStaff);

    $baselineCount = TicketEvent::query()->count();

    expect(fn () => app(AddStaffMessage::class)->execute(
        staff: $deletableStaff,
        ticket: $ticket->fresh(),
        body: 'Illegal jump Open -> Resolved',
        isInternal: false,
        nextStatus: TicketStatus::Resolved,
    ))->toThrow(InvalidTicketStatusTransition::class);

    expect(TicketEvent::query()->count())->toBe($baselineCount);

    $deletableStaff->delete();

    $priorityEvent = $ticket->events()->where('type', TicketEventType::PriorityChanged)->with('user')->sole();
    expect($priorityEvent->user_id)->toBeNull()
        ->and($priorityEvent->actorLabel())->toBe('Temp Admin');
});

it('records unassignment ticket_events when company or agent scope changes clear incompatible assignees', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $admin = User::factory()->admin()->create(['name' => 'Root Admin']);
    $agent = User::factory()->agent()->create(['name' => 'Scoped Agent']);
    $agent->companies()->attach($companyA);

    $customer = Customer::factory()->create(['company_id' => $companyA->id]);
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'Scope check', 'Body');
    app(AssignTicket::class)->execute($ticket, $agent, $admin);

    // Moving customer to companyB unassigns $agent and records Assigned(to: null)
    app(AssignCustomerCompany::class)->execute($customer, $companyB, $admin);
    expect($ticket->fresh()->assignee_id)->toBeNull()
        ->and($ticket->events()->where('type', TicketEventType::Assigned)->count())->toBe(2);

    // Re-attach & re-assign, then detach via SyncCompanyAgents
    $agent->companies()->attach($companyB);
    app(AssignTicket::class)->execute($ticket->fresh(), $agent, $admin);
    app(SyncCompanyAgents::class)->execute($companyB, [], $admin);
    expect($ticket->fresh()->assignee_id)->toBeNull()
        ->and($ticket->events()->where('type', TicketEventType::Assigned)->count())->toBe(4);

    // Re-attach & re-assign, then detach via SyncAgentCompanies
    $agent->companies()->attach($companyB);
    app(AssignTicket::class)->execute($ticket->fresh(), $agent, $admin);
    app(SyncAgentCompanies::class)->execute($agent->fresh(), [$companyA->id], $admin);
    expect($ticket->fresh()->assignee_id)->toBeNull()
        ->and($ticket->events()->where('type', TicketEventType::Assigned)->count())->toBe(6);
});
