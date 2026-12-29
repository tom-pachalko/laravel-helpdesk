# Impl 7.2 — Ticket Events & Queued Redis Mail Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver transactional `ticket_events` audit logging across all ticket lifecycle mutations, a chronological **Activity** timeline on Filament `ViewTicket`, and after-commit Laravel Domain Events + auto-discovered Listeners + `ShouldQueue` Markdown Mailables delivered via Redis (`make queue-work`) → Mailpit across slices 7.2a–7.2c.

**Architecture:** Write `ticket_events` rows synchronously inside each mutating Action's `DB::transaction` via `RecordTicketEvent` (typed by `TicketEventType` and `StatusTransitionSource`, with explicit optional staff/customer `$actor` parameters and zero `auth()` coupling in Actions). Emit Domain Events implementing `ShouldDispatchAfterCommit` from ticket Actions, handled by auto-discovered Listeners in `app/Listeners/` that filter the Variant A notification rules and enqueue `Mailable implements ShouldQueue, ShouldQueueAfterCommit` (`#[DeleteWhenMissingModels]`) jobs onto Redis, resolving guest vs customer CTA URLs dynamically at render time via `TicketNotificationLink`.

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Redis queue (`QUEUE_CONNECTION=redis`, `sync` in tests), Mailpit (`mailpit:1025`, `array` mailer in tests), Livewire 4 (`^4.4`), Filament v5 (`^5.0`), Pest 5, Laravel Pint, Larastan (level 5), PHPMD (`make qa`, `make test`).

**Spec:** [`docs/superpowers/specs/2026-12-29-impl-7-2-events-and-mail-design.md`](../specs/2026-12-29-impl-7-2-events-and-mail-design.md)

## Global Constraints

- Framework & runtime: Laravel 13 (`^13.17`), Livewire 4 (`^4.4`), and Filament v5 (`^5.0`) on PHP 8.5-fpm via Makefile wrappers (`make test`, `make qa`, `make artisan cmd="..."`, `make queue-work`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Pause after each slice/task, summarize changes and verification output, and wait for explicit user OK before starting the next slice.
- Existing `ticket_events` schema is used as-is (no new migration): `user_id` references staff `users` only (`null` for customer/guest/system actors, with snapshot actor metadata stored in JSON `payload`).
- Do **not** add manual `Event::listen(...)` calls in `AppServiceProvider` — Laravel 13 auto-discovers `app/Listeners/*` via typed `handle()` methods (manual registration would double-send emails).
- All Domain Events implement `ShouldDispatchAfterCommit`, and all Mailables implement `ShouldQueue` + `ShouldQueueAfterCommit` with `#[DeleteWhenMissingModels]`.
- Keep `App\Filament\Resources\Tickets\Pages\ViewTicket` at ≤ 13 class couplings (PHPMD `CouplingBetweenObjects`), avoid optional boolean flag parameters (PHPMD `BooleanArgumentFlag`), and call `loadMissing(...)` on relations used in `ViewTicket` and Mailable `content()` so `Model::preventLazyLoading()` never throws.
- Repo surface (code, email templates, UI copy, comments, docs) is English.

## Review Focus

1. **No double-email on public staff reply with status transition, and zero leak on internal notes:** Posting a public staff reply that transitions `InProgress → Resolved` writes two chronological `ticket_events` rows (`staff_replied` then `status_changed`) but queues **only one** email (`StaffRepliedToTicketMail`, never `TicketStatusChangedMail`), while an `is_internal = true` note writes `internal_note_added` and queues **zero** emails (pinned in Task 1 and Task 2).
2. **Transaction rollback atomicity (`afterCommit`):** When an outer `DB::transaction` throws (e.g. illegal status transition in `AddStaffMessage` or an exception inside a wrapping transaction), neither `ticket_events` rows remain in the database nor any Domain Event / queued Mailable is dispatched (pinned in Task 1 and Task 2).
3. **Guest tracking link lifecycle & Redis worker serialization round-trip:** Unclaimed guest emails render a valid signed `/tickets/track/{trackingToken}` URL, plain tracking code, and the claim-expiry footer note linking to `/portal`; if the guest claims the ticket (`customer_id !== null`, `tracking_token === null`) before Mailable rendering, `TicketNotificationLink::forRequester()` switches cleanly to `/portal/tickets/{id}` without crashing on a `null` `trackingToken`, and `unserialize(serialize($mailable))->render()` succeeds for every Mailable under `Model::preventLazyLoading()` (pinned in Task 2).
4. **Staff notification noise & authorization guards:** Self-assignment (`actor->id === assignee->id`), unassignment (`assignee === null`), and intermediate standalone transitions (`Open → InProgress`, `InProgress → WaitingCustomer`, `Closed → Open`) queue **zero** emails; deactivated staff (`is_active = false`) or agents lacking `TicketPolicy::view` access never receive `TicketAssignedMail` or `CustomerRepliedToTicketMail`; and no-op priority/assignee updates write zero spurious `ticket_events` (pinned in Task 1 and Task 2).
5. **Deleted staff fallback & PHPMD coupling ceiling on Filament `ViewTicket`:** Rendering `ViewTicket` Activity timeline for guest, customer, active staff, deleted staff (`user_id` nulled via `nullOnDelete()`, falling back to `payload['actor_name']`), and cascading unassignments triggers zero `LazyLoadingViolationException`, and `ViewTicket.php` adds zero new `use` imports so `make qa` passes cleanly (pinned in Task 1 and Task 3).

## File Map

| Path | Responsibility |
|------|----------------|
| `app/Enums/TicketEventType.php` | Backed string enum (`created`, `claimed`, `customer_replied`, `staff_replied`, `internal_note_added`, `status_changed`, `priority_changed`, `assigned`) + `label(): string` |
| `app/Enums/StatusTransitionSource.php` | Backed string enum (`standalone`, `staff_reply`, `customer_reply`) distinguishing standalone vs reply-driven transitions |
| `app/Models/TicketEvent.php` | Enum cast `'type' => TicketEventType::class` + `actorLabel(): string` and `summary(): string` timeline presenters |
| `app/Actions/Tickets/RecordTicketEvent.php` | Synchronous transactional writer inserting `TicketEvent` rows with normalized `user_id` and snapshot actor `payload` |
| `app/Actions/Tickets/{CreateGuestTicket,CreateCustomerTicket,ClaimGuestTicket,AddCustomerReply,AddStaffMessage,TransitionTicketStatus,UpdateTicketPriority,AssignTicket}.php` | Record `ticket_events` inside `DB::transaction` (Task 1) and dispatch after-commit Domain Events (Task 2) |
| `app/Actions/Customers/AssignCustomerCompany.php`, `app/Actions/Staff/{SyncAgentCompanies,SyncCompanyAgents}.php` | Record `assigned` (`to_assignee_id: null`, `reason`) on tickets whose incompatible `assignee_id` is cleared |
| `app/Filament/Resources/{Tickets/Actions/TicketHeaderActions,Tickets/Tables/TicketsTable,Customers/Tables/CustomersTable,Companies/Pages/CreateCompany,Companies/Pages/EditCompany,Users/Pages/CreateUser,Users/Pages/EditUser}.php` | Pass authenticated `auth('web')->user()` staff `$actor` into mutation Actions |
| `app/Support/TicketNotificationLink.php` | Resolve dynamic requester CTA (`url`, `label`, `trackingCode`) and staff `/admin/tickets/{id}` URL at Mailable render time |
| `app/Events/{TicketCreated,StaffRepliedToTicket,TicketStatusChanged,TicketAssigned,CustomerRepliedToTicket}.php` | Domain Events implementing `ShouldDispatchAfterCommit` |
| `app/Listeners/{SendTicketCreatedMail,SendStaffRepliedMail,SendTicketStatusChangedMail,SendTicketAssignedMail,SendCustomerRepliedMail}.php` | Auto-discovered Listeners enforcing Variant A rules and queueing Mailables via `Mail::to(...)->queue(...)` |
| `app/Mail/{TicketCreatedMail,StaffRepliedToTicketMail,TicketStatusChangedMail,TicketAssignedMail,CustomerRepliedToTicketMail}.php` + `resources/views/mail/tickets/*.blade.php` | Queued Markdown Mailables (`ShouldQueue`, `ShouldQueueAfterCommit`, `#[DeleteWhenMissingModels]`, `loadMissing()` in `content()`) |
| `app/Filament/Resources/Tickets/Pages/ViewTicket.php` + `resources/views/filament/resources/tickets/pages/view-ticket.blade.php` | `ticketEvents(): Collection` query + chronological **Activity** section |
| `docs/plans/helpdesk.md` | Sync § B.7 (`7.2 Mail & ticket_events`) summary and plan link |

---

### Task 1: Slice 7.2a — `TicketEventType`, `StatusTransitionSource`, `TicketEvent` presenters, `RecordTicketEvent`, and transactional audit integration across Actions & Filament

**Files:**
- Create: `app/Enums/TicketEventType.php`
- Create: `app/Enums/StatusTransitionSource.php`
- Modify: `app/Models/TicketEvent.php`
- Create: `app/Actions/Tickets/RecordTicketEvent.php`
- Modify: `app/Actions/Tickets/CreateGuestTicket.php`
- Modify: `app/Actions/Tickets/CreateCustomerTicket.php`
- Modify: `app/Actions/Tickets/ClaimGuestTicket.php`
- Modify: `app/Actions/Tickets/TransitionTicketStatus.php`
- Modify: `app/Actions/Tickets/AddCustomerReply.php`
- Modify: `app/Actions/Tickets/AddStaffMessage.php`
- Modify: `app/Actions/Tickets/UpdateTicketPriority.php`
- Modify: `app/Actions/Tickets/AssignTicket.php`
- Modify: `app/Actions/Customers/AssignCustomerCompany.php`
- Modify: `app/Actions/Staff/SyncAgentCompanies.php`
- Modify: `app/Actions/Staff/SyncCompanyAgents.php`
- Modify: `app/Filament/Resources/Tickets/Actions/TicketHeaderActions.php`
- Modify: `app/Filament/Resources/Tickets/Tables/TicketsTable.php`
- Modify: `app/Filament/Resources/Customers/Tables/CustomersTable.php`
- Modify: `app/Filament/Resources/Companies/Pages/CreateCompany.php`
- Modify: `app/Filament/Resources/Companies/Pages/EditCompany.php`
- Modify: `app/Filament/Resources/Users/Pages/CreateUser.php`
- Modify: `app/Filament/Resources/Users/Pages/EditUser.php`
- Modify: `tests/Feature/Domain/TransitionTicketStatusTest.php`
- Modify: `tests/Feature/Guest/CreateGuestTicketTest.php`
- Create: `tests/Feature/Domain/RecordTicketEventsTest.php`

**Interfaces:**
- Produces:
  - `TicketEventType` (`Created='created'`, `Claimed='claimed'`, `CustomerReplied='customer_replied'`, `StaffReplied='staff_replied'`, `InternalNoteAdded='internal_note_added'`, `StatusChanged='status_changed'`, `PriorityChanged='priority_changed'`, `Assigned='assigned'`, `label(): string`)
  - `StatusTransitionSource` (`Standalone='standalone'`, `StaffReply='staff_reply'`, `CustomerReply='customer_reply'`)
  - `TicketEvent::actorLabel(): string`, `TicketEvent::summary(): string`
  - `RecordTicketEvent::execute(Ticket $ticket, TicketEventType $type, User|Customer|null $actor = null, array $payload = []): TicketEvent`
  - `TransitionTicketStatus::execute(Ticket $ticket, TicketStatus $to, User|Customer|null $actor = null, StatusTransitionSource $source = StatusTransitionSource::Standalone): Ticket`
  - `UpdateTicketPriority::execute(Ticket $ticket, TicketPriority $priority, ?User $actor = null): Ticket`
  - `AssignTicket::execute(Ticket $ticket, ?User $assignee, ?User $actor = null): Ticket`
  - `AssignCustomerCompany::execute(Customer $customer, ?Company $company, ?User $actor = null): Customer`
  - `SyncAgentCompanies::execute(User $staff, array $companyIds, ?User $actor = null): User`
  - `SyncCompanyAgents::execute(Company $company, array $agentIds, ?User $actor = null): Company`

- [x] **Step 1: Write the failing audit tests in `tests/Feature/Domain/RecordTicketEventsTest.php` and update `tests/Feature/Domain/TransitionTicketStatusTest.php` & `tests/Feature/Guest/CreateGuestTicketTest.php`**

In `tests/Feature/Domain/TransitionTicketStatusTest.php`, replace `it('does not write ticket events yet', ...)` with `it('records a status_changed ticket event with from, to, and source payload', ...)` asserting 1 `TicketEvent` with `type === TicketEventType::StatusChanged` and `payload` matching `from: 'open'`, `to: 'in_progress'`, `source: 'standalone'`.

In `tests/Feature/Guest/CreateGuestTicketTest.php`, update `->and(TicketEvent::query()->count())->toBe(0)` to assert 1 `TicketEvent` with `type === TicketEventType::Created`, `user_id === null`, `payload['actor_type'] === 'guest'`, and `payload['actor_name'] === 'Jane Guest'`.

Create `tests/Feature/Domain/RecordTicketEventsTest.php` covering:

```php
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
```

- [x] **Step 2: Run the targeted tests to verify RED**

Run: `make artisan cmd="test tests/Feature/Domain/RecordTicketEventsTest.php tests/Feature/Domain/TransitionTicketStatusTest.php tests/Feature/Guest/CreateGuestTicketTest.php"`
Expected: FAIL (`App\Enums\TicketEventType` not found).

- [x] **Step 3: Implement `TicketEventType`, `StatusTransitionSource`, `TicketEvent` presenters, `RecordTicketEvent`, Action integrations, and Filament `$actor` pass-through**

- `app/Enums/TicketEventType.php`: backed `string` enum with the 8 cases and `label(): string` from the spec.
- `app/Enums/StatusTransitionSource.php`: backed `string` enum (`Standalone = 'standalone'`, `StaffReply = 'staff_reply'`, `CustomerReply = 'customer_reply'`).
- `app/Models/TicketEvent.php`: add `'type' => TicketEventType::class` cast and implement `actorLabel(): string` (`$this->user?->name ?? $actorName ?? 'System'`, appending `' (Customer)'` or `' (Guest)'` for `customer`/`guest` `actor_type`) and `summary(): string` (resolving enum labels via `TicketStatus::tryFrom` / `TicketPriority::tryFrom`, singular/plural attachment counts `1 attachment` / `N attachments`, and assigned/reassigned/unassigned phrasing).
- `app/Actions/Tickets/RecordTicketEvent.php`: implement `execute(Ticket $ticket, TicketEventType $type, User|Customer|null $actor = null, array $payload = []): TicketEvent` merging normalized `actor_type` / `actor_name` (and `customer_id` for `Customer`) with `$payload`.
- Wire `RecordTicketEvent` inside each Action's `DB::transaction`:
  - `CreateGuestTicket` (`Created` with `actor_type: 'guest'`, `actor_name: $ticket->requester_name`, `message_id`).
  - `CreateCustomerTicket` (`Created` with `actor: $customer`, `message_id`, `attachments_count: count($attachments)`).
  - `ClaimGuestTicket` (capture previous assignee ID & name before update; record `Claimed` with `actor: $customer`, and if previous assignee was cleared to `null`, also record `Assigned` with `actor: $customer`, `from_assignee_id`, `from_assignee_name`, `to_assignee_id: null`, `to_assignee_name: null`, `reason: 'company_scope_mismatch'`).
  - `TransitionTicketStatus` (`execute(Ticket $ticket, TicketStatus $to, User|Customer|null $actor = null, StatusTransitionSource $source = StatusTransitionSource::Standalone): Ticket` recording `StatusChanged` with `from`, `to`, `source`).
  - `AddCustomerReply` (record `CustomerReplied` with `actor: $customer`, `message_id`, `attachments_count: count($attachments)` right after creating `$message`, then call `$this->transitionTicketStatus->execute($ticket, $target, $customer, StatusTransitionSource::CustomerReply)` when `$target !== null`, then store attachments).
  - `AddStaffMessage` (record `InternalNoteAdded` or `StaffReplied` with `actor: $staff`, `message_id`, `attachments_count: count($attachments)` right after creating `$message`, then call `$this->transitionTicketStatus->execute($ticket, $nextStatus, $staff, StatusTransitionSource::StaffReply)` when `! $isInternal && $nextStatus !== null && $nextStatus !== $ticket->status`, then store attachments).
  - `UpdateTicketPriority` (accept `?User $actor = null`; if `$ticket->priority === $priority`, return `$ticket` without writing an event; otherwise update and record `PriorityChanged`).
  - `AssignTicket` (accept `?User $actor = null`; if `$ticket->assignee_id === $assignee?->id`, return `$ticket` without writing an event; otherwise resolve previous assignee name safely via `relationLoaded('assignee')` or `User::query()->whereKey(...)->value('name')`, update `assignee_id`, and record `Assigned`).
  - `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents` (accept optional `?User $actor = null`; before clearing `assignee_id` on incompatible tickets, load affected tickets with `assignee:id,name`, update `assignee_id => null`, and record `Assigned` with `to_assignee_id: null`, `to_assignee_name: null`, and `reason`).
- Update Filament call sites (`TicketHeaderActions`, `TicketsTable`, `CustomersTable`, `CreateCompany`, `EditCompany`, `CreateUser`, `EditUser`) to pass `$staff = auth('web')->user(); $actor = $staff instanceof User ? $staff : null;` into those Actions.

- [x] **Step 4: Run full test suite and quality gate**

Run: `make test && make qa`
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 7.2a changes and verification output. Wait for user OK before Task 2.

---

### Task 2: Slice 7.2b — `TicketNotificationLink`, after-commit Domain Events, auto-discovered Listeners, and `ShouldQueue` Markdown Mailables

**Files:**
- Create: `app/Support/TicketNotificationLink.php`
- Create: `app/Events/TicketCreated.php`
- Create: `app/Events/StaffRepliedToTicket.php`
- Create: `app/Events/TicketStatusChanged.php`
- Create: `app/Events/TicketAssigned.php`
- Create: `app/Events/CustomerRepliedToTicket.php`
- Create: `app/Mail/TicketCreatedMail.php`
- Create: `app/Mail/StaffRepliedToTicketMail.php`
- Create: `app/Mail/TicketStatusChangedMail.php`
- Create: `app/Mail/TicketAssignedMail.php`
- Create: `app/Mail/CustomerRepliedToTicketMail.php`
- Create: `resources/views/mail/tickets/created.blade.php`
- Create: `resources/views/mail/tickets/staff-replied.blade.php`
- Create: `resources/views/mail/tickets/status-changed.blade.php`
- Create: `resources/views/mail/tickets/assigned.blade.php`
- Create: `resources/views/mail/tickets/customer-replied.blade.php`
- Create: `app/Listeners/SendTicketCreatedMail.php`
- Create: `app/Listeners/SendStaffRepliedMail.php`
- Create: `app/Listeners/SendTicketStatusChangedMail.php`
- Create: `app/Listeners/SendTicketAssignedMail.php`
- Create: `app/Listeners/SendCustomerRepliedMail.php`
- Modify: `app/Actions/Tickets/CreateGuestTicket.php`
- Modify: `app/Actions/Tickets/CreateCustomerTicket.php`
- Modify: `app/Actions/Tickets/AddStaffMessage.php`
- Modify: `app/Actions/Tickets/TransitionTicketStatus.php`
- Modify: `app/Actions/Tickets/AssignTicket.php`
- Modify: `app/Actions/Tickets/AddCustomerReply.php`
- Create: `tests/Feature/Mail/TicketMailNotificationsTest.php`

**Interfaces:**
- Consumes: `StatusTransitionSource`, `TicketStatus`, updated ticket Actions (Task 1)
- Produces:
  - `TicketNotificationLink::forRequester(Ticket $ticket): self` (`public readonly string $url`, `public readonly string $label`, `public readonly ?string $trackingCode`) and `TicketNotificationLink::forStaff(Ticket $ticket): string`
  - Events (`implements ShouldDispatchAfterCommit`):
    - `TicketCreated(public Ticket $ticket)`
    - `StaffRepliedToTicket(public Ticket $ticket, public Message $message, public User $staff, public TicketStatus $previousStatus, public TicketStatus $currentStatus)`
    - `TicketStatusChanged(public Ticket $ticket, public TicketStatus $from, public TicketStatus $to, public ?User $actor, public StatusTransitionSource $source)`
    - `TicketAssigned(public Ticket $ticket, public ?User $assignee, public ?User $actor)`
    - `CustomerRepliedToTicket(public Ticket $ticket, public Message $message, public Customer $customer)`
  - Mailables (`implements ShouldQueue, ShouldQueueAfterCommit`, `#[DeleteWhenMissingModels]`):
    - `TicketCreatedMail(public Ticket $ticket)`
    - `StaffRepliedToTicketMail(public Ticket $ticket, public Message $message, public User $staff, public TicketStatus $previousStatus, public TicketStatus $currentStatus)`
    - `TicketStatusChangedMail(public Ticket $ticket, public TicketStatus $from, public TicketStatus $to)`
    - `TicketAssignedMail(public Ticket $ticket, public User $assignee, public ?User $actor)`
    - `CustomerRepliedToTicketMail(public Ticket $ticket, public Message $message, public Customer $customer)`

- [x] **Step 1: Write the failing notification & Mailable tests in `tests/Feature/Mail/TicketMailNotificationsTest.php`**

```php
<?php

use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Actions\Tickets\CreateGuestTicket;
use App\Actions\Tickets\TransitionTicketStatus;
use App\Enums\TicketStatus;
use App\Mail\CustomerRepliedToTicketMail;
use App\Mail\StaffRepliedToTicketMail;
use App\Mail\TicketAssignedMail;
use App\Mail\TicketCreatedMail;
use App\Mail\TicketStatusChangedMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

it('queues TicketCreatedMail for guest (with signed link, tracking code, and claim-expiry note) and customer (with portal link), adapting safely if claimed before render', function () {
    Mail::fake();

    $guestTicket = app(CreateGuestTicket::class)->execute(
        requesterName: 'Greg Guest',
        requesterEmail: 'greg@example.com',
        subject: 'Invoice PDF broken',
        body: 'Cannot open April PDF.',
    );

    $customer = Customer::factory()->create(['email' => 'claire@example.com']);
    $customerTicket = app(CreateCustomerTicket::class)->execute(
        customer: $customer,
        subject: 'SSO question',
        body: 'Need SAML metadata.',
    );

    Mail::assertQueuedCount(2);

    Mail::assertQueued(TicketCreatedMail::class, function (TicketCreatedMail $mail) use ($guestTicket): bool {
        if (! $mail->hasTo('greg@example.com') || $mail->ticket->id !== $guestTicket->id) {
            return false;
        }

        $html = unserialize(serialize($mail))->render();

        return str_contains($html, '/tickets/track/'.$guestTicket->tracking_token)
            && str_contains($html, 'signature=')
            && str_contains($html, (string) $guestTicket->tracking_token)
            && str_contains($html, 'Once claimed into a customer account, this guest tracking link expires')
            && str_contains($html, route('portal.home'));
    });

    Mail::assertQueued(TicketCreatedMail::class, function (TicketCreatedMail $mail) use ($customerTicket): bool {
        if (! $mail->hasTo('claire@example.com') || $mail->ticket->id !== $customerTicket->id) {
            return false;
        }

        $html = unserialize(serialize($mail))->render();

        return str_contains($html, route('portal.tickets.show', $customerTicket))
            && ! str_contains($html, 'Once claimed into a customer account');
    });

    // Claim guest ticket before worker renders an already-serialized guest TicketCreatedMail
    $serializedBeforeClaim = serialize(new TicketCreatedMail($guestTicket));
    $gregCustomer = Customer::factory()->create(['email' => 'greg@example.com']);
    app(ClaimGuestTicket::class)->execute($gregCustomer, (string) $guestTicket->tracking_token);

    $renderedAfterClaim = unserialize($serializedBeforeClaim)->render();
    expect($renderedAfterClaim)->toContain(route('portal.tickets.show', $guestTicket))
        ->and($renderedAfterClaim)->not->toContain('/tickets/track/');
});

it('queues a single StaffRepliedToTicketMail when a public staff reply transitions status to Resolved, and queues zero mail for internal notes', function () {
    Storage::fake('local');
    Mail::fake();

    $customer = Customer::factory()->create(['email' => 'buyer@example.com']);
    $agent = User::factory()->agent()->create(['name' => 'Support Sam']);
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'Order delay', 'Where is my package?');
    app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::InProgress, $agent);

    Mail::fake(); // reset after setup

    // Internal note -> zero mail
    app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket->fresh(),
        body: 'CONFIDENTIAL_INTERNAL_NOTE_TEXT',
        isInternal: true,
    );
    Mail::assertNothingQueued();

    // Public reply transitioning InProgress -> Resolved -> exactly ONE mail (StaffRepliedToTicketMail, not TicketStatusChangedMail)
    app(AddStaffMessage::class)->execute(
        staff: $agent,
        ticket: $ticket->fresh(),
        body: 'Your package has been delivered.',
        isInternal: false,
        nextStatus: TicketStatus::Resolved,
        attachments: [UploadedFile::fake()->createWithContent('pod.txt', 'Delivered 10:00')],
    );

    Mail::assertQueuedCount(1);
    Mail::assertNotQueued(TicketStatusChangedMail::class);
    Mail::assertQueued(StaffRepliedToTicketMail::class, function (StaffRepliedToTicketMail $mail): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('buyer@example.com')
            && str_contains($html, 'Support Sam')
            && str_contains($html, 'Your package has been delivered.')
            && str_contains($html, 'Resolved')
            && str_contains($html, '1 attachment')
            && ! str_contains($html, 'CONFIDENTIAL_INTERNAL_NOTE_TEXT');
    });
});

it('queues TicketStatusChangedMail only on standalone transitions to Resolved or Closed', function () {
    $customer = Customer::factory()->create(['email' => 'status@example.com']);
    $admin = User::factory()->admin()->create();
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'Check transitions', 'Body');

    Mail::fake();

    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::InProgress, $admin);
    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::WaitingCustomer, $admin);
    Mail::assertNothingQueued();

    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::Resolved, $admin);
    Mail::assertQueuedCount(1);
    Mail::assertQueued(TicketStatusChangedMail::class, function (TicketStatusChangedMail $mail): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('status@example.com')
            && str_contains($html, 'Resolved');
    });

    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::Closed, $admin);
    Mail::assertQueuedCount(2);

    // Reopening Closed -> Open does not queue status email
    app(TransitionTicketStatus::class)->execute($ticket->fresh(), TicketStatus::Open, $admin);
    Mail::assertQueuedCount(2);
});

it('enforces staff notification rules for TicketAssignedMail and CustomerRepliedToTicketMail (skipping self-assign, unassign, inactive, and unauthorized agents)', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $admin = User::factory()->admin()->create(['name' => 'Admin Boss', 'email' => 'admin@example.com']);
    $agentA = User::factory()->agent()->create(['name' => 'Agent A', 'email' => 'agenta@example.com']);
    $agentA->companies()->attach($companyA);

    $customer = Customer::factory()->create(['company_id' => $companyA->id, 'name' => 'Carl Client']);
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'API 500', 'Getting 500 on /v1');

    Mail::fake();

    // Unassigned ticket customer reply -> zero mail
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Any update?');
    Mail::assertNothingQueued();

    // Self-assign -> zero mail
    app(AssignTicket::class)->execute($ticket->fresh(), $agentA, $agentA);
    Mail::assertNothingQueued();

    // Unassign -> zero mail
    app(AssignTicket::class)->execute($ticket->fresh(), null, $admin);
    Mail::assertNothingQueued();

    // Admin assigns Agent A -> 1 TicketAssignedMail to Agent A
    app(AssignTicket::class)->execute($ticket->fresh(), $agentA, $admin);
    Mail::assertQueuedCount(1);
    Mail::assertQueued(TicketAssignedMail::class, function (TicketAssignedMail $mail) use ($ticket): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('agenta@example.com')
            && str_contains($html, '/admin/tickets/'.$ticket->id)
            && str_contains($html, 'Admin Boss');
    });

    // Customer reply while assigned to active Agent A -> 1 CustomerRepliedToTicketMail
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Here is request ID 123.');
    Mail::assertQueuedCount(2);
    Mail::assertQueued(CustomerRepliedToTicketMail::class, function (CustomerRepliedToTicketMail $mail) use ($ticket): bool {
        $html = unserialize(serialize($mail))->render();

        return $mail->hasTo('agenta@example.com')
            && str_contains($html, 'Carl Client')
            && str_contains($html, 'Here is request ID 123.')
            && str_contains($html, '/admin/tickets/'.$ticket->id);
    });

    // Deactivated assignee -> zero mail on customer reply
    $agentA->update(['is_active' => false]);
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Ping while agent inactive.');
    Mail::assertQueuedCount(2);

    // Reactivate agent but strip company access (simulate stale assignee_id) -> zero mail due to TicketPolicy::view guard
    $agentA->update(['is_active' => true]);
    $agentA->companies()->sync([$companyB->id]);
    app(AddCustomerReply::class)->execute($customer, $ticket->fresh(), 'Ping after company mismatch.');
    Mail::assertQueuedCount(2);
});

it('dispatches zero queued emails when an outer database transaction rolls back', function () {
    Mail::fake();

    expect(function (): void {
        DB::transaction(function (): void {
            app(CreateGuestTicket::class)->execute(
                requesterName: 'Rollback User',
                requesterEmail: 'rollback@example.com',
                subject: 'Should never send',
                body: 'Transaction fails after action.',
            );

            throw new RuntimeException('Simulated outer transaction failure');
        });
    })->toThrow(RuntimeException::class);

    Mail::assertNothingQueued();
});
```

- [x] **Step 2: Run the targeted mail test to verify RED**

Run: `make artisan cmd="test tests/Feature/Mail/TicketMailNotificationsTest.php"`
Expected: FAIL (`TicketCreatedMail` not queued / class not found).

- [x] **Step 3: Implement `TicketNotificationLink`, Domain Events (`ShouldDispatchAfterCommit`), Mailables (`ShouldQueue`, `ShouldQueueAfterCommit`, `#[DeleteWhenMissingModels]`), Markdown views, auto-discovered Listeners, and Action event dispatching**

- `app/Support/TicketNotificationLink.php`: implement `forRequester(Ticket $ticket): self` (`portal.tickets.show` when `$ticket->customer_id !== null`, signed `tickets.track` + `$ticket->tracking_token` when `$ticket->tracking_token !== null`, fallback `tickets.track.lookup`) and `forStaff(Ticket $ticket): string` (`url("/admin/tickets/{$ticket->id}")`).
- Create the 5 Event classes in `app/Events/` (`implements ShouldDispatchAfterCommit`, using `Dispatchable`, `SerializesModels`).
- Dispatch Events inside `CreateGuestTicket`, `CreateCustomerTicket`, `AddStaffMessage` (only when `! $isInternal`, capturing `$previousStatus = $ticket->status` before transition and `$currentStatus = $ticket->status` after), `TransitionTicketStatus`, `AssignTicket` (only when `$previousAssigneeId !== $assignee?->id`), and `AddCustomerReply`.
- Create the 5 Mailable classes in `app/Mail/` (`extends Mailable implements ShouldQueue, ShouldQueueAfterCommit`, `#[DeleteWhenMissingModels]`, using `Queueable`, `SerializesModels`), calling `loadMissing(...)` inside `content()` (`['customer']` / `['attachments']`) and rendering Markdown templates in `resources/views/mail/tickets/{created,staff-replied,status-changed,assigned,customer-replied}.blade.php` (including the guest claim-expiry note linking to `route('portal.home')` whenever `$link->trackingCode !== null`).
- Create the 5 auto-discovered Listeners in `app/Listeners/` enforcing Variant A conditions and calling `Mail::to($recipientEmail)->queue(new ...Mail(...))`. Do **not** register manual listeners in `AppServiceProvider`.

- [x] **Step 4: Run full test suite and quality gate**

Run: `make test && make qa`
Expected: PASS (all tests green, including all 90+ existing feature tests running synchronously against `MAIL_MAILER=array` under `Model::preventLazyLoading()`; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 7.2b changes and verification output. Wait for user OK before Task 3.

---

### Task 3: Slice 7.2c — Filament `ViewTicket` Activity timeline section and canonical plan sync

**Files:**
- Modify: `app/Filament/Resources/Tickets/Pages/ViewTicket.php`
- Modify: `resources/views/filament/resources/tickets/pages/view-ticket.blade.php`
- Modify: `docs/plans/helpdesk.md`
- Create: `tests/Feature/Filament/TicketActivityTimelineTest.php`

**Interfaces:**
- Consumes: `Ticket::events()`, `TicketEvent::summary()`, `TicketEvent::actorLabel()` (Task 1)
- Produces: `ViewTicket::ticketEvents(): Collection` (`Collection<int, \App\Models\TicketEvent>`, zero new `use` imports in `ViewTicket.php`) and `<x-filament::section heading="Activity">` in `view-ticket.blade.php`

- [ ] **Step 1: Write the failing Filament Activity timeline test in `tests/Feature/Filament/TicketActivityTimelineTest.php`**

```php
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
        ->assertSee('Status changed from Open to In progress');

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
```

- [ ] **Step 2: Run the targeted Filament test to verify RED**

Run: `make artisan cmd="test tests/Feature/Filament/TicketActivityTimelineTest.php"`
Expected: FAIL (`Activity` / `Ticket created` not rendered on `ViewTicket`).

- [ ] **Step 3: Implement `ViewTicket::ticketEvents()`, render the `Activity` section in `view-ticket.blade.php`, and sync `docs/plans/helpdesk.md`**

- In `app/Filament/Resources/Tickets/Pages/ViewTicket.php` (adding **zero** new `use` statements so PHPMD `CouplingBetweenObjects` stays at 13):
  - Add `/** @return Collection<int, \App\Models\TicketEvent> */ public function ticketEvents(): Collection` returning `$this->ticketRecord()->events()->with('user')->orderBy('created_at')->orderBy('id')->get();`.
- In `resources/views/filament/resources/tickets/pages/view-ticket.blade.php`, beneath the reply `<form>`, add `<x-filament::section heading="Activity">` iterating `$this->ticketEvents()` (`wire:key="ticket-event-{{ $event->id }}"`) with `$event->summary()`, `$event->actorLabel()`, and `$event->created_at?->format('M j, Y H:i')`, with `@empty` fallback `"No activity recorded yet."`.
- In `docs/plans/helpdesk.md`, update § B.7 bullet `7.2 Mail & ticket_events` to summarize the delivered `TicketEventType` audit log, `ViewTicket` Activity timeline, after-commit Domain Events + queued Redis Mailables (`make queue-work` → Mailpit), and link [`docs/superpowers/plans/2026-12-29-impl-7-2-events-and-mail.md`](../superpowers/plans/2026-12-29-impl-7-2-events-and-mail.md).

- [x] **Step 4: Run full test suite and quality gate**

Run: `make test && make qa`
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for final review and Senior Code Reviewer pass**

Summarize Slice 7.2c changes, run the Senior Code Reviewer subagent pass across Impl 7.2, and present final status for user review and optional commit.
