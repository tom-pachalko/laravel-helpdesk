# Impl 7.2 — `ticket_events` audit history & queued Redis mail — design

Date: 2026-12-29  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.7 (part 2 of 2; part 1 covered private attachments in [`2026-12-28-impl-7-1-attachments-design.md`](./2026-12-28-impl-7-1-attachments-design.md))  
Related: [`2026-12-18-laravel-mechanisms-map-design.md`](./2026-12-18-laravel-mechanisms-map-design.md), [`2026-12-18-impl-2-domain-model-design.md`](./2026-12-18-impl-2-domain-model-design.md), [`2026-12-22-impl-4-guest-portal-design.md`](./2026-12-22-impl-4-guest-portal-design.md), [`2026-12-22-impl-5-customer-portal-design.md`](./2026-12-22-impl-5-customer-portal-design.md), [`2026-12-23-impl-6-filament-panel-design.md`](./2026-12-23-impl-6-filament-panel-design.md)

## Intent and Why

Canonical plan item **B.7** was split into **Impl 7.1 (Private attachments — complete)** and **Impl 7.2 (`ticket_events` + queued Redis mail → Mailpit)**.

Today:
- The `ticket_events` table and `TicketEvent` model (`ticket_id`, nullable staff `user_id`, `type`, JSON `payload`, `Ticket::events()`) exist from Impl 2, but zero application actions write audit rows yet, and Filament's `ViewTicket` shows no activity timeline.
- Mailpit (`mailpit:1025`, UI `http://localhost:8025`), Redis (`QUEUE_CONNECTION=redis`), and `make queue-work` exist from Impl 1, and customer email verification / password reset use Laravel's auth notifications, but ticket lifecycle operations (guest/customer ticket creation, public staff replies, status resolution/closure, agent assignment, and customer replies) neither emit domain events nor queue email notifications.

Impl 7.2 delivers:
1. **Transactional audit history (`ticket_events`)** across all key ticket lifecycle mutations, rendered as a chronological **Activity** timeline on Filament's `ViewTicket` (`/admin/tickets/{record}`) for staff.
2. **After-commit Domain Events + auto-discovered Listeners + `ShouldQueue` Markdown Mailables** delivered via **Redis (`make queue-work`) → Mailpit**, completing the MVP Laravel mechanisms showcase (`Events` + `ShouldQueue` mail + `Jobs` + `Redis` + `DB::transaction` in Actions) without notification spam or duplicate emails.

## Goals, Non-Goals, and Anti-Goals

### Goals

- Introduce backed string enum `App\Enums\TicketEventType` (`created`, `claimed`, `customer_replied`, `staff_replied`, `internal_note_added`, `status_changed`, `priority_changed`, `assigned`) cast on `TicketEvent::$type`, and centralized writer `App\Actions\Tickets\RecordTicketEvent` invoked **inside** each mutating Action's `DB::transaction`.
- Pass explicit optional actor context (`?User $actor = null` / `User|Customer|null`) into staff/shared mutation Actions (`TransitionTicketStatus`, `UpdateTicketPriority`, `AssignTicket`, `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents`) so domain actions remain pure and independent of HTTP session `auth()`.
- Record `assigned` (`to_assignee_id = null`) audit events not only on manual unassignment in `AssignTicket`, but also when an incompatible assignee is automatically cleared during `ClaimGuestTicket`, `AssignCustomerCompany`, `SyncAgentCompanies`, or `SyncCompanyAgents`.
- Render a chronological **Activity** section at the bottom of Filament `ViewTicket` (`/admin/tickets/{record}`) showing human-readable event descriptions, actor labels, and timestamps with eager-loaded relations (`Model::preventLazyLoading()` safe).
- Emit after-commit Laravel Domain Events (`ShouldDispatchAfterCommit`) from ticket Actions and handle them via auto-discovered Listeners (`app/Listeners/`) that queue `Mailable implements ShouldQueue` (`Mail::to(...)->queue(...)`) for the **Variant A** notification matrix:
  1. **Ticket created** (`CreateGuestTicket`, `CreateCustomerTicket`) → email to requester (`Guest` receives signed `/tickets/track/{trackingToken}` link + tracking code; `Customer` receives `/portal/tickets/{ticket}` link).
  2. **Public staff reply** (`AddStaffMessage` with `is_internal = false`) → single email to requester (includes updated status note if the reply also transitioned status; **never** triggers a second separate `TicketStatusChangedMail`, and **never** sends mail for `is_internal = true` notes).
  3. **Standalone status change to `Resolved` or `Closed`** (`TransitionTicketStatus` invoked outside a reply) → email to requester.
  4. **Ticket assigned to active staff** (`AssignTicket` when `assignee !== null`, `assignee->is_active === true`, and `actor?->id !== assignee->id`) → email to the newly assigned staff user (skipping self-assignment and unassignment).
  5. **Customer reply on an assigned ticket** (`AddCustomerReply` when `$ticket->assignee` is present, `is_active === true`, and authorized via `TicketPolicy::view`) → email to the assigned staff user.
- Update the two pre-7.2 placeholder assertions (`tests/Feature/Domain/TransitionTicketStatusTest.php` and `tests/Feature/Guest/CreateGuestTicketTest.php`) that previously asserted `TicketEvent::query()->count() === 0`, and cover all audit events, listener rules, after-commit semantics, Mailable rendering, and `ViewTicket` Activity UI with Pest feature tests.

### Non-Goals

- **No customer-portal (`/portal`) or guest (`/tickets/track/{token}`) activity timeline UI** (Option 1 — customers and guests already see current ticket status and public conversation messages; internal staff assignments, priority changes, and internal-note events remain staff-only in `/admin`).
- **No broadcast emails to all staff on unassigned new tickets**, and **no requester emails on intermediate standalone transitions** (`Open → InProgress`, `InProgress → WaitingCustomer`, `Closed → Open`).
- **No Horizon, Reverb/WebSockets, outbound HTTP webhooks, notification preference toggles, or inbound email-to-ticket parsing** (Phase 2 / out of MVP scope).

### Anti-Goals (failures even if code runs)

- Sending **two** emails to a requester when a staff member posts a public reply that simultaneously transitions ticket status (e.g. `Open → WaitingCustomer` or `InProgress → Resolved`).
- Leaking any `is_internal = true` note body, existence, or attachment info to a customer or guest via email.
- Dispatching a queued job to Redis **before** the outermost `DB::transaction` commits (`config/queue.php` has `'after_commit' => false` on `redis`), risking worker `ModelNotFoundException` races or sending emails for rolled-back transactions.
- Sending staff emails to deactivated staff (`is_active = false`), sending customer-reply emails to an agent who no longer has `TicketPolicy::view` access, or emailing an agent when they click *Assign to me* on a ticket themselves.
- Crashing a queued guest-ticket Mailable if the guest claims the ticket (`tracking_token` becomes `null`, `customer_id` becomes non-null) before the Redis worker renders the email, or crashing on deleted records (`$deleteWhenMissingModels = true`).
- Double-registering listeners in `AppServiceProvider` on top of Laravel 13's automatic `app/Listeners` discovery (which would send every email twice).
- Triggering `LazyLoadingViolationException` inside `ViewTicket` or inside Mailable Blade rendering, or violating Pint / Larastan level 5 / PHPMD rules (`BooleanArgumentFlag`, `CouplingBetweenObjects ≤ 13`, `TooManyPublicMethods ≤ 10`, `UnusedFormalParameter`).

## Constraints

- **Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm, Redis queue (`QUEUE_CONNECTION=redis` in `.env`, `sync` in `phpunit.xml`), Mailpit (`mailpit:1025` in `.env`, `array` mailer in `phpunit.xml`), Livewire 4, Filament v5, Pest 5 + Pint + Larastan (level 5) + PHPMD (`make qa`).
- **Existing `ticket_events` schema (no migration needed):**
  - `id`, `ticket_id` (`cascadeOnDelete`), `user_id` (`nullable`, FK to `users.id` with `nullOnDelete`), `type` (`string`), `payload` (`json`, nullable), `timestamps`.
  - Because `user_id` references staff `users` only, customer/guest/system-triggered events store `user_id = null` and capture actor metadata in `payload`.
- **PHPMD coupling note on `ViewTicket.php`:** `App\Filament\Resources\Tickets\Pages\ViewTicket` currently uses all 13 of PHPMD's allowed `CouplingBetweenObjects` class couplings. Querying `$this->ticketRecord()->events()->with('user')->orderBy('created_at')->orderBy('id')->get()` in `ViewTicket` and placing event presentation logic on `TicketEvent` (or a Blade-invoked presenter) adds **zero** new class couplings to `ViewTicket.php`.
- **PHPMD `BooleanArgumentFlag` rule:** Do not add optional `bool $flag = false` arguments to Action methods; use explicit enums (e.g. `StatusTransitionSource`) where call-site context differs.
- **Process:** No `git` commands executed by the agent; incremental slices with mandatory user checkpoints after each slice; English repo surface.

## Approaches Considered

### Approach 1 (Selected): Transactional `RecordTicketEvent` Action + After-Commit Domain Events (`ShouldDispatchAfterCommit`) → Listeners → `ShouldQueue` Mailables

Write `ticket_events` synchronously inside each Action's `DB::transaction` via `RecordTicketEvent`, while emitting Domain Events marked `ShouldDispatchAfterCommit` (`TicketCreated`, `StaffRepliedToTicket`, `CustomerRepliedToTicket`, `TicketStatusChanged`, `TicketAssigned`) that auto-discovered Listeners in `app/Listeners/` translate into `Mailable implements ShouldQueue` jobs on Redis.

- **Pros:** 100% atomic DB audit trail (rolls back cleanly if attachment storage or validation throws); `Event::fake()` in unit/feature tests never silently disables `ticket_events` persistence; zero pre-commit Redis race conditions; clean showcase of Laravel Actions + Events + Listeners + Queued Markdown Mailables.
- **Cons:** Introduces small, focused Event, Listener, and Mailable classes per notification flow.

### Approach 2: Pure Event-Bus Persistence (Synchronous DB Listener + After-Commit Mail Listener)

Emit Domain Events inside the transaction and use one synchronous listener to write `ticket_events` and a second `ShouldHandleEventsAfterCommit` listener to queue Mailables.

- **Pros:** Actions only call `event(...)`.
- **Cons:** Calling `Event::fake()` in tests disables `ticket_events` DB writes; splits transactional vs after-commit timing subtly across listeners on the same event.

### Approach 3: Eloquent Model Observers (`TicketObserver` & `MessageObserver`)

Observe Eloquent `created` / `updated` hooks on `Ticket` and `Message` to infer domain events from dirty columns.

- **Pros:** Minimal edits to existing Actions.
- **Cons:** Loses high-level intent (a staff reply with status transition triggers both observers independently and risks double-emailing without hacky model flags); relies on global `auth()` for actor attribution; misses query-builder bulk updates (`AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents`).

**Decision:** User selected **Approach 1** with **Variant A** (focused 5-scenario email matrix) and **Option 1** (staff-only Activity timeline on Filament `ViewTicket`).

---

## Detailed Design

### 1. User-Decided Product & Architecture Choices

1. **Email Notification Matrix (Variant A):**
   - **To Requester (`Guest` or `Customer`):**
     1. **Ticket created** (`CreateGuestTicket`, `CreateCustomerTicket`).
     2. **Public staff reply** (`AddStaffMessage` where `is_internal = false`; single combined notification even if status changed at the same time; zero email on `is_internal = true`).
     3. **Standalone status change to `Resolved` or `Closed`** (`TransitionTicketStatus` invoked directly by staff, not via a reply).
   - **To Active Staff (`User` with `is_active = true`):**
     4. **Ticket assigned** (`AssignTicket` when assigned to an active user other than the acting staff member; no email on self-assign or unassign).
     5. **Customer reply** (`AddCustomerReply` when ticket currently has an active, authorized `assignee`).
2. **Audit Event Catalog (`TicketEventType`) & Visibility (Option 1):**
   - Eight event types recorded in `ticket_events`: `created`, `claimed`, `customer_replied`, `staff_replied`, `internal_note_added`, `status_changed`, `priority_changed`, `assigned`.
   - Displayed exclusively to staff in a chronological **Activity** section on Filament `ViewTicket` (`/admin/tickets/{record}`).
3. **Architecture (Approach 1):**
   - `RecordTicketEvent` writes synchronously inside `DB::transaction`.
   - Domain Events implement `ShouldDispatchAfterCommit`; auto-discovered Listeners in `app/Listeners/` enqueue `ShouldQueue` Mailables onto Redis (`make queue-work` → Mailpit).

### 2. Audit History: `TicketEventType`, `RecordTicketEvent`, and Action Integration

#### `App\Enums\TicketEventType` (`string`)

| Case | Value | `label()` |
|------|-------|-----------|
| `Created` | `'created'` | `'Ticket created'` |
| `Claimed` | `'claimed'` | `'Ticket claimed'` |
| `CustomerReplied` | `'customer_replied'` | `'Customer replied'` |
| `StaffReplied` | `'staff_replied'` | `'Public reply added'` |
| `InternalNoteAdded` | `'internal_note_added'` | `'Internal note added'` |
| `StatusChanged` | `'status_changed'` | `'Status changed'` |
| `PriorityChanged` | `'priority_changed'` | `'Priority changed'` |
| `Assigned` | `'assigned'` | `'Assignment updated'` |

#### `App\Enums\StatusTransitionSource` (`string`)

- `Standalone = 'standalone'`
- `StaffReply = 'staff_reply'`
- `CustomerReply = 'customer_reply'`

Used on `TransitionTicketStatus::execute(...)` and `TicketStatusChanged` so nested reply transitions still record `status_changed` in `ticket_events` without sending a second email alongside `StaffRepliedToTicketMail` (and without using a PHPMD-forbidden boolean flag parameter).

#### `App\Models\TicketEvent` Updates

- Cast `'type' => TicketEventType::class` alongside `'payload' => 'array'` in `casts()`.
- Add presentation helpers on `TicketEvent` (keeping `ViewTicket.php` coupling count unchanged):
  - `actorLabel(): string` — returns `$this->user?->name ?? $this->payload['actor_name'] ?? 'System'`, appending `' (Customer)'` when `payload['actor_type'] === 'customer'` or `' (Guest)'` when `payload['actor_type'] === 'guest'`.
  - `summary(): string` — formats a clear English description from `$this->type` and `$this->payload`, e.g.:
    - `Created`: `"Ticket created"`
    - `Claimed`: `"Ticket claimed by customer account"`
    - `CustomerReplied`: `"Customer reply posted"` (+ `" (N attachments)"` when `attachments_count > 0`)
    - `StaffReplied`: `"Public reply posted"` (+ `" (N attachments)"` when `attachments_count > 0`)
    - `InternalNoteAdded`: `"Internal note added"` (+ `" (N attachments)"` when `attachments_count > 0`)
    - `StatusChanged`: `"Status changed from {FromLabel} to {ToLabel}"` (resolving labels via `TicketStatus::tryFrom(...)`)
    - `PriorityChanged`: `"Priority changed from {FromLabel} to {ToLabel}"` (resolving labels via `TicketPriority::tryFrom(...)`)
    - `Assigned`: `"Assigned to {to_assignee_name}"`, `"Unassigned (previously {from_assignee_name})"`, or `"Reassigned from {from_assignee_name} to {to_assignee_name}"`.

#### `App\Actions\Tickets\RecordTicketEvent`

- Signature:
  ```php
  /**
   * @param  array<string, mixed>  $payload
   */
  public function execute(
      Ticket $ticket,
      TicketEventType $type,
      User|Customer|null $actor = null,
      array $payload = [],
  ): TicketEvent
  ```
- Sets `user_id = $actor instanceof User ? $actor->id : null`.
- Merges normalized actor metadata into `payload` (unless explicit guest metadata was supplied by `CreateGuestTicket`):
  - When `$actor instanceof User`: `'actor_type' => 'staff'`, `'actor_name' => $actor->name`.
  - When `$actor instanceof Customer`: `'actor_type' => 'customer'`, `'actor_name' => $actor->name`, `'customer_id' => $actor->id`.
  - When `$actor === null` and `'actor_type'` not already provided in `$payload`: `'actor_type' => 'system'`, `'actor_name' => 'System'`.

#### Action-by-Action Audit & Event Wiring

| Action | Updated Signature (backward-compatible defaults) | `ticket_events` Written (inside `DB::transaction`) | Domain Event Dispatched (`ShouldDispatchAfterCommit`) |
|--------|--------------------------------------------------|----------------------------------------------------|-------------------------------------------------------|
| `CreateGuestTicket` | unchanged | `Created` (`actor_type: 'guest'`, `actor_name: $ticket->requester_name`, `message_id`) | `TicketCreated($ticket)` |
| `CreateCustomerTicket` | unchanged | `Created` (`actor: $customer`, `message_id`, `attachments_count`) | `TicketCreated($ticket)` |
| `ClaimGuestTicket` | unchanged | `Claimed` (`actor: $customer`); plus `Assigned` (`from_assignee_id/name` → `null`, `reason: 'company_scope_mismatch'`) if an incompatible assignee was cleared | *(none)* |
| `AddCustomerReply` | unchanged | `CustomerReplied` (`actor: $customer`, `message_id`, `attachments_count`), followed by `TransitionTicketStatus(..., actor: $customer, source: CustomerReply)` when status changes | `CustomerRepliedToTicket($ticket, $message, $customer)` |
| `AddStaffMessage` | unchanged | `InternalNoteAdded` or `StaffReplied` (`actor: $staff`, `message_id`, `attachments_count`), followed by `TransitionTicketStatus(..., actor: $staff, source: StaffReply)` when `!$isInternal` and status changes | When `!$isInternal`: `StaffRepliedToTicket($ticket, $message, $staff, $previousStatus, $currentStatus)`; when `$isInternal`: *(none)* |
| `TransitionTicketStatus` | `execute(Ticket $ticket, TicketStatus $to, User\|Customer\|null $actor = null, StatusTransitionSource $source = StatusTransitionSource::Standalone): Ticket` | `StatusChanged` (`actor: $actor`, `from: $from->value`, `to: $to->value`, `source: $source->value`) | `TicketStatusChanged($ticket, $from, $to, $actor instanceof User ? $actor : null, $source)` |
| `UpdateTicketPriority` | `execute(Ticket $ticket, TicketPriority $priority, ?User $actor = null): Ticket` | If `$ticket->priority !== $priority`: `PriorityChanged` (`actor: $actor`, `from`, `to`); no-op if unchanged | *(none)* |
| `AssignTicket` | `execute(Ticket $ticket, ?User $assignee, ?User $actor = null): Ticket` | If `$ticket->assignee_id !== $assignee?->id`: `Assigned` (`actor: $actor`, `from_assignee_id`, `from_assignee_name`, `to_assignee_id`, `to_assignee_name`); no-op if unchanged | If changed: `TicketAssigned($ticket, $assignee, $actor)` |
| `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents` | add optional `?User $actor = null` | For each ticket whose incompatible `assignee_id` is cleared to `null`: `Assigned` (`actor: $actor`, `from_assignee_id`, `from_assignee_name`, `to_assignee_id: null`, `to_assignee_name: null`, `reason`) | *(none — unassignment does not email)* |

Filament call sites (`TicketHeaderActions`, `TicketsTable`, `CustomersTable`, `EditCompany`, `CreateCompany`, `EditUser`, `CreateUser`) pass the authenticated staff `User` (`auth('web')->user()`) as `$actor` into those Actions.

### 3. Domain Events, Auto-Discovered Listeners, and Queued Mailables

#### Event Discovery & After-Commit Guarantees

- All 5 Event classes in `app/Events/` implement `Illuminate\Contracts\Events\ShouldDispatchAfterCommit` and use `Dispatchable` + `SerializesModels`.
  - Even though `config/queue.php` leaves `connections.redis.after_commit = false`, `ShouldDispatchAfterCommit` guarantees Laravel holds the event until the **outermost** `DB::transaction` commits and drops it if the transaction rolls back.
- Listeners live in `app/Listeners/` with a single typed `handle(<Event> $event): void` method. Laravel 13 auto-discovers `app/Listeners` automatically — **do not** add manual `Event::listen(...)` bindings in `AppServiceProvider`.
- All 5 Mailables in `app/Mail/` implement `Illuminate\Contracts\Queue\ShouldQueue`, use `Queueable` + `SerializesModels`, set `public bool $deleteWhenMissingModels = true;`, and call `loadMissing(...)` on required relations inside `content()` so `Model::preventLazyLoading()` never throws during synchronous test rendering or Redis `queue:work` execution.

#### Dynamic Requester Action Link (`App\Support\TicketNotificationLink`)

Because a guest ticket (`customer_id === null`, `tracking_token !== null`) could be claimed by a customer (`customer_id !== null`, `tracking_token === null`) *between* queueing and worker execution, requester Mailables resolve their CTA link dynamically from the current `Ticket` state at render time via `App\Support\TicketNotificationLink`:
- If `$ticket->customer_id !== null`:
  - `url`: `route('portal.tickets.show', $ticket)`
  - `label`: `'View Ticket in Customer Portal'`
  - `trackingCode`: `null`
- Else if `$ticket->tracking_token !== null`:
  - `url`: `URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token])`
  - `label`: `'Track Ticket Status'`
  - `trackingCode`: `$ticket->tracking_token`
  - Guest email footer note (rendered whenever `trackingCode !== null`): *"Once claimed into a customer account, this guest tracking link expires and the ticket will be available in your Customer Portal (`route('portal.home')`)."*
- Else (defensive fallback if data was anomalous):
  - `url`: `route('tickets.track.lookup')`
  - `label`: `'Open Ticket Lookup'`
  - `trackingCode`: `null`

For staff Mailables (`TicketAssignedMail`, `CustomerRepliedToTicketMail`), `TicketNotificationLink::forStaff(Ticket $ticket): string` returns `url("/admin/tickets/{$ticket->id}")` (matching Filament's `TicketResource` view route without coupling Mailables to Filament panel request context inside a CLI Redis worker).

#### Mailables & Listener Rules Summary

1. **`App\Events\TicketCreated` → `App\Listeners\SendTicketCreatedMail` → `App\Mail\TicketCreatedMail`**
   - Recipient: `$ticket->customer?->email ?? $ticket->requester_email`.
   - Subject: `"[Ticket #{$ticket->id}] Request received: {$ticket->subject}"`.
   - Template (`resources/views/mail/tickets/created.blade.php` using `<x-mail::message>`): greeting, ticket `#id` & subject, initial status (`Open`), CTA button via `TicketNotificationLink`, and (when `trackingCode !== null`) the plain tracking code for `/tickets/track` lookup.
2. **`App\Events\StaffRepliedToTicket` → `App\Listeners\SendStaffRepliedMail` → `App\Mail\StaffRepliedToTicketMail`**
   - Dispatched only when `$message->is_internal === false`.
   - Recipient: `$ticket->customer?->email ?? $ticket->requester_email`.
   - Subject: `"[Ticket #{$ticket->id}] New reply: {$ticket->subject}"`.
   - Template (`resources/views/mail/tickets/staff-replied.blade.php`): staff responder name, reply message body, attachment count note (if `$message->attachments->isNotEmpty()`), status transition note if `$previousStatus !== $currentStatus` (e.g. *"Ticket status updated from Open to Waiting for customer."*), and CTA button via `TicketNotificationLink`.
3. **`App\Events\TicketStatusChanged` → `App\Listeners\SendTicketStatusChangedMail` → `App\Mail\TicketStatusChangedMail`**
   - Listener condition: queues mail **only if** `$event->source === StatusTransitionSource::Standalone` **and** `in_array($event->to, [TicketStatus::Resolved, TicketStatus::Closed], true)`.
   - Recipient: `$ticket->customer?->email ?? $ticket->requester_email`.
   - Subject: `"[Ticket #{$ticket->id}] Status updated to {$event->to->label()}: {$ticket->subject}"`.
   - Template (`resources/views/mail/tickets/status-changed.blade.php`): previous status → new status, ticket subject, CTA button via `TicketNotificationLink`, and short note that customers can reply in the portal if further help is needed.
4. **`App\Events\TicketAssigned` → `App\Listeners\SendTicketAssignedMail` → `App\Mail\TicketAssignedMail`**
   - Listener condition: queues mail **only if** `$event->assignee !== null`, `$event->assignee->is_active === true`, **and** `$event->actor?->id !== $event->assignee->id`.
   - Recipient: `$event->assignee->email`.
   - Subject: `"[Ticket #{$ticket->id}] Assigned to you: {$ticket->subject}"`.
   - Template (`resources/views/mail/tickets/assigned.blade.php`): ticket `#id`, subject, priority & status labels, requester name/email, assigned-by actor name (if present), and button linking to `/admin/tickets/{$ticket->id}`.
5. **`App\Events\CustomerRepliedToTicket` → `App\Listeners\SendCustomerRepliedMail` → `App\Mail\CustomerRepliedToTicketMail`**
   - Listener condition: loads `$assignee = $event->ticket->assignee`; queues mail **only if** `$assignee !== null`, `$assignee->is_active === true`, **and** `$assignee->can('view', $event->ticket)`.
   - Recipient: `$assignee->email`.
   - Subject: `"[Ticket #{$ticket->id}] Customer reply: {$ticket->subject}"`.
   - Template (`resources/views/mail/tickets/customer-replied.blade.php`): customer name, reply body, attachment count note (if any), current ticket status label, and button linking to `/admin/tickets/{$ticket->id}`.

### 4. Filament Staff UI: `ViewTicket` Activity Section

- **`App\Filament\Resources\Tickets\Pages\ViewTicket`:**
  - Add `ticketEvents(): Collection` returning:
    ```php
    return $this->ticketRecord()
        ->events()
        ->with('user')
        ->orderBy('created_at')
        ->orderBy('id')
        ->get();
    ```
    (Adds 1 public method — `ViewTicket` goes from 6 to 7 public methods, well below PHPMD's max 10, and adds 0 new imports so `CouplingBetweenObjects` stays at 13).
- **`resources/views/filament/resources/tickets/pages/view-ticket.blade.php`:**
  - Beneath the reply composer `<form>`, render `<x-filament::section heading="Activity">`:
    - Chronological list (`@forelse ($this->ticketEvents() as $event)`) with `wire:key="ticket-event-{{ $event->id }}"`, `$event->summary()`, `$event->actorLabel()`, and `$event->created_at?->format('M j, Y H:i')`.
    - Empty state fallback (`"No activity recorded yet."`) for legacy/factory-created tickets that have no event rows.
  - Because `ViewTicket` re-renders as a Livewire component after `submitMessage()` and header actions (`assignToMe`, `assign`, `changeStatus`, `changePriority`), newly recorded `ticket_events` appear in the **Activity** section immediately without a manual page refresh.

### 5. Canonical Plan Sync (`docs/plans/helpdesk.md`)

- Update § B.7 (`7.2 Mail & ticket_events`) in `docs/plans/helpdesk.md` once implementation is complete to document the delivered `TicketEventType` audit log, `ViewTicket` Activity timeline, after-commit Domain Events + queued Redis Mailables, and link the Impl 7.2 implementation plan.

### 6. What Is Left to the Builder / Implementation Plan

- Exact Markdown copy and spacing inside `resources/views/mail/tickets/*.blade.php` and Tailwind/Filament list styling in `view-ticket.blade.php`.
- `Database\Factories\TicketEventFactory` (optional convenience if helpful for UI tests; action tests should exercise real Actions).
- Slice decomposition:
  - **Slice 7.2a:** `TicketEventType`, `StatusTransitionSource`, `TicketEvent` enum cast & `summary()`/`actorLabel()` helpers, `RecordTicketEvent`, and transactional audit integration across all ticket/company/staff Actions + Filament `$actor` wiring + updating `TransitionTicketStatusTest` & `CreateGuestTicketTest` + comprehensive audit Pest tests.
  - **Slice 7.2b:** `TicketNotificationLink`, Domain Events (`ShouldDispatchAfterCommit`), auto-discovered Listeners (`app/Listeners/`), and `ShouldQueue` Markdown Mailables (`app/Mail/` + `resources/views/mail/tickets/*`) + Pest tests verifying Variant A rules (`Mail::fake()` / `Mail::assertQueued`, no double-email on staff reply + status change, no email on internal note or self-assign or inactive staff, rollback safety, and guest/customer link rendering under `Model::preventLazyLoading()`).
  - **Slice 7.2c:** Filament `ViewTicket` **Activity** timeline section + Pest feature tests (`ViewTicket` renders chronological activity across replies, status/priority changes, and assignments without lazy-loading violations) + `docs/plans/helpdesk.md` § B.7 sync + full `make test && make qa`.
