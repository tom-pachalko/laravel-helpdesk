# Impl 6 — Company panel (Filament) — design

Date: 2026-12-23  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.6  
Related: [`2026-12-18-impl-2-domain-model-design.md`](./2026-12-18-impl-2-domain-model-design.md), [`2026-12-21-impl-3-auth-and-roles-design.md`](./2026-12-21-impl-3-auth-and-roles-design.md), [`2026-12-22-impl-5-customer-portal-design.md`](./2026-12-22-impl-5-customer-portal-design.md)

## Intent and Why

Impl 2–5 delivered the domain model, dual-guard authentication (`web` for staff `User`, `customer` for portal `Customer`), public guest ticket submission/tracking, and the authenticated customer portal. Staff (`agent` and `admin`) still need an operational workspace to sign in, triage and work the ticket queue, send public replies or internal notes, transition statuses and priorities, assign tickets, and manage staff, companies, and customer-to-company memberships.

During Impl 6 design review we also normalized company ownership cleanly: **company membership belongs strictly to `Customer` (`Ticket → Customer → Company`), and `tickets.company_id` is removed**. Unclaimed guest tickets (`customer_id = null`) and unassigned customer tickets (`customer.company_id = null`) are company-less (visible to all active agents and admins), while assigning or changing `customer.company_id` immediately governs all of that customer's tickets without any redundant column synchronization.

Impl 6 introduces the **Filament v5** staff panel at `/admin` on the `web` guard so:

1. **Active Agents and Admins** can work the ticket queue (scoped via `Ticket::scopeVisibleTo($staff)`), view full threads including internal notes (`is_internal = true`), post public replies (optionally transitioning status in one step via `TransitionTicketStatus`) or internal notes, and manage assignee, status, and priority through explicit workflow actions.
2. **Agents** can browse a read-only directory of `Customers` belonging to their assigned companies, while **Admins** see all customers (including unassigned `company_id = null`) and can assign/change a customer's `Company` — automatically clearing any `tickets.assignee_id` that is no longer eligible for the customer's new company.
3. **Admins** can manage `Companies` and `Staff` (`Users`, company memberships, and an `is_active` access flag so departing staff lose panel access and open ticket assignments while preserving authorship of historical `Support` messages).

## Goals, Non-Goals, and Anti-Goals

### Goals

- **Normalize `Ticket → Customer → Company` & add `users.is_active`:**
  - Drop `tickets.company_id` via migration (`Ticket` derives its company solely through `$ticket->customer?->company`), updating `Ticket`, `Company::tickets()` (`HasManyThrough`), `Ticket::scopeVisibleTo()`, `TicketPolicy`, `CreateGuestTicket`, `CreateCustomerTicket`, `ClaimGuestTicket`, `TicketFactory`, `DatabaseSeeder`, and affected Impl 2–5 tests.
  - Add `users.is_active` (`boolean`, default `true`) via migration so staff accounts can be deactivated without nullifying `messages.user_id` on historical support replies.
- **Install and configure Filament v5** (`filament/filament: ^5.0`, compatible with Laravel 13 and Livewire 4) with a single staff panel (`id: 'admin'`, `path: 'admin'`, `authGuard: 'web'`, built-in Filament login) gated by `User implements FilamentUser` (`$this->is_active && in_array($this->role, [Role::Admin, Role::Agent], true)`).
- Add `label(): string` helpers to `TicketPriority` and `Role` (matching `TicketStatus::label()`), add `Customer::tickets(): HasMany`, `User::messages(): HasMany`, `User::assignedTickets(): HasMany`, and expose `TransitionTicketStatus::allowedTargetsFor(TicketStatus $from): array` (`list<TicketStatus>`) as the single source of truth for legal transitions.
- Encapsulate all staff/admin writes in transactional Actions under `app/Actions/`:
  - `AddStaffMessage`: creates a public staff reply (`is_internal = false`) or internal note (`is_internal = true`) and, for public replies only, optionally runs a legal status transition via `TransitionTicketStatus` (otherwise calling `$ticket->touch()`).
  - `AssignTicket`: validates that a non-null assignee is active (`is_active === true`) and eligible for the ticket's company (`Role::Admin`, or company-less ticket, or `Role::Agent` attached to `ticket->resolvedCompanyId()`), and updates `assignee_id` (supporting `null` unassignment and `"Assign to me"`).
  - `UpdateTicketPriority`: updates `tickets.priority`.
  - `AssignCustomerCompany`: Admin-only update of `customers.company_id` that clears `assignee_id` on any of that customer's tickets whose current assignee is not eligible for the new company.
  - `ClaimGuestTicket` update: after linking `customer_id`, clears `assignee_id` if the ticket's existing assignee is not eligible for `$customer->company_id`.
  - `SyncAgentCompanies` / `SyncCompanyAgents` / staff deactivation & role-demotion cleanup: synchronizes `company_user` memberships and clears `tickets.assignee_id` whenever a staff member is deactivated (`is_active = false`), demoted to `Agent`, or detached from a company whose tickets they were assigned to.
- Enforce authorization through Laravel Policies (`TicketPolicy`, `CustomerPolicy`, `CompanyPolicy`, `UserPolicy`) + `manage-staff` Gate.
- Deliver 4 Filament Resources (`TicketResource`, `CustomerResource`, `CompanyResource`, `UserResource`) with eager-loaded queries (`Model::preventLazyLoading()` safe) and modular table/schema/action helpers so `make qa` (Pint, Larastan level 5, PHPMD including `CouplingBetweenObjects`) stays green.

### Non-Goals

- **No file attachment uploads/downloads, outbound email notifications, or `ticket_events` audit rows** (deferred to Impl 7; encapsulating mutations in `app/Actions/` prepares clean hook points for Impl 7).
- **No dashboard analytics/charts, SLA timers, or bulk status transitions** in MVP.
- **No 2FA, Socialite, Reverb live-polling, or Horizon** (deferred to Phase 2).
- **No direct company assignment on tickets, no customer creation/deletion in Filament, and no ticket/message deletion** in MVP (company belongs strictly to `Customer`; customers self-register in `/portal`; ticket history is closed via `TicketStatus::Closed`).

### Anti-Goals (failures even if code runs)

- Allowing an inactive `User` (`is_active = false`) or a `Customer` (authenticated on the `customer` guard) to access `/admin`, or signing in on `/admin/login` to affect the `customer` guard session (and forcing an already-deactivated `User` with an existing session out of panel actions via `canAccessPanel` / policy checks).
- Hard-deleting a `User` who has authored `messages` (`messages.user_id` has `nullOnDelete()`, which would misattribute past `Support` replies as anonymous guest messages).
- Allowing an `Agent` to view, reply to, or mutate a ticket belonging to a customer of a company they are not assigned to, or to view `Customers` outside their assigned companies (including `company_id = null` customers).
- Allowing an `Agent` to access `CompanyResource`, `UserResource`, or customer company assignment.
- Providing a raw `EditTicket` form that bypasses `TransitionTicketStatus` or allows assigning an inactive user or an agent from Company B to a ticket of Company A.
- Leaving orphaned `tickets.assignee_id` pointing to an inactive user or an `Agent` who cannot view the ticket after a customer's company changes, a guest ticket is claimed by a company customer, or a staff user's companies/role/`is_active` change.
- Triggering `LazyLoadingViolationException` on any Filament list/view page or silencing PHPMD/PHPStan rules without discussion.

## Constraints

- **Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.4`), Filament v5 (`^5.0`), Pest 5 + Pint + Larastan (level 5) + PHPMD (`make qa`).
- **PHPMD `CouplingBetweenObjects` & `codesize`:** `phpmd.xml` enforces `design.xml` (`CouplingBetweenObjects` max 13 dependencies per class) and `codesize.xml` across `app/`. Filament resources must delegate table definitions, infolist/form schemas, and header actions into small dedicated classes under `app/Filament/Resources/<Name>/...` rather than putting all imports into one monolithic `*Resource.php` class.
- **Guard isolation:** Panel uses `authGuard('web')`. `bootstrap/app.php` customer redirects (`/login`, `/portal`) remain intact for customer routes while Filament's panel `Authenticate` middleware redirects unauthenticated `/admin*` requests to `/admin/login`.
- **Process:** No `git` commands executed by the agent; incremental slices with checkpoints after each slice; English repo surface.

## Approaches Considered

### Approach 1 (Selected): Explicit Domain Actions + Workflow-Driven `ViewTicket` (No Raw `EditTicket`) + Modular Filament v5 Resources

Keep all business writes and cross-model invariants in framework-agnostic `app/Actions/` classes, enforce permissions via Policies, build `TicketResource` around `ListTickets` + an operational `ViewTicket` page (metadata schema, header workflow modal actions, chronological thread with public/internal badges, and a native Filament message/status composer), and decompose Filament resource tables/schemas/actions into focused classes.

- **Pros:** Impossible to bypass `TransitionTicketStatus` or company-assignee rules; native Filament v5 look-and-feel (light/dark mode, modal confirmations, toast notifications); modular classes stay comfortably within PHPMD coupling/complexity limits; actions provide direct integration points for Impl 7 (`ticket_events` + queued mail).
- **Cons:** Slightly more small classes (`app/Actions/` + modular Filament schema/table helpers + 3 new Policies) than inline modal closures.

### Approach 2: Standard Filament CRUD (`EditTicket` + `MessagesRelationManager`) + Eloquent Observers

Use Filament's generated `EditTicket` form for status/priority/assignee edits, render messages in a `MessagesRelationManager` table, and enforce invariants in `CustomerObserver` / `TicketObserver`.

- **Pros:** Minimal custom Filament page code.
- **Cons:** A relation-manager table is poor UX for reading a conversation and cannot combine *"send public reply + transition status"* in one form; `EditTicket` exposes raw field edits alongside workflow rules; `belongsToMany` `company_user` changes do not fire standard Eloquent `updated` model events.

### Approach 3: Filament Panel Shell + Standalone Custom Livewire 4 Thread Component Inside `ViewTicket`

Same `Actions` and `Policies` as Approach 1, but embed a custom non-Filament Livewire component (`App\Livewire\Staff\StaffTicketThread`) with raw Tailwind Blade markup inside `ViewTicket`.

- **Pros:** Mirrors `App\Livewire\Portal\TicketThread` from Impl 5.
- **Cons:** Requires manual styling to match Filament's theme/dark mode instead of leveraging Filament's native form components and notifications.

**Decision:** User selected **Approach 1**.

---

## Detailed Design

### 1. User-Decided Decisions

1. **Four navigation resources (Variant A):**
   - `Tickets` — visible to active `Agent` and `Admin` (scoped via `Ticket::scopeVisibleTo($staff)`).
   - `Customers` — `Admin` sees all customers and can assign/change their `company_id`; `Agent` gets a **read-only** list restricted strictly to customers belonging to the agent's assigned companies (`company_id !== null`).
   - `Companies` — `Admin` only (CRUD + assigned agents).
   - `Staff` (`UserResource`) — `Admin` only (`manage-staff`: create/edit `agent` and `admin` users, `is_active` toggle, and assigned companies).
2. **Ticket thread reply + status combo (Variant 1):**
   - On `ViewTicket`, staff can post either a **Public reply** (`is_internal = false`) or an **Internal note** (`is_internal = true`).
   - When `Public reply` is selected, the form shows an optional *"Status after sending"* select populated strictly from `TransitionTicketStatus::allowedTargetsFor($ticket->status)` (plus keeping the current status). Internal notes never change ticket status.
   - `ViewTicket` also provides dedicated **Change status**, **Change priority**, **Assign to me**, and **Assign** header actions.
3. **Normalized company ownership (`Ticket → Customer → Company`):**
   - Drop `tickets.company_id`. A ticket's company is always `$ticket->customer?->company` (`null` for unclaimed guest tickets and for unassigned customers).
   - Company assignment is managed exclusively by `Admin` on `Customer`.
4. **Staff offboarding & authorship safety (Option 1A):**
   - Add `users.is_active` (`boolean`, default `true`). Deactivating a staff user blocks `/admin` access (`canAccessPanel` + middleware/policy check) and clears their `tickets.assignee_id` assignments while keeping all historical `messages.user_id` intact.
   - Hard `DELETE` on `User` is permitted only for another user (`$actor->id !== $target->id`) who has authored zero messages (`! $target->messages()->exists()`).
5. **Confirmed proposals / builder calls:**
   - Panel path: `/admin` (`web` guard).
   - Eligible `assignee` for a ticket: any active `Admin` (`is_active = true`), plus any active `Agent` attached to `$ticket->resolvedCompanyId()` (or any active `Agent` when `$ticket->resolvedCompanyId() === null`).
   - Detaching an agent from a company, demoting an `Admin` to `Agent`, deactivating a user, changing a customer's company, or claiming a guest ticket into a company customer account all clear incompatible `tickets.assignee_id` values to `null`.
   - No UI deletion for `Tickets`, `Messages`, or `Customers` in MVP; `Admin` cannot delete, deactivate, or demote their own `User` record.

### 2. Schema Migrations, Models, Enums, and Policies

- **Migrations:**
  1. `drop_company_id_from_tickets_table`:
     - `up()`: `$table->dropConstrainedForeignId('company_id');`
     - `down()`: re-adds nullable constrained `company_id` (`nullOnDelete()`) after `id` and backfills `tickets.company_id` from `customers.company_id` via `DB::table`.
  2. `add_is_active_to_users_table`:
     - `up()`: `$table->boolean('is_active')->default(true)->after('role');`
     - `down()`: `$table->dropColumn('is_active');`
- **Enums:**
  - `TicketPriority::label(): string` → `'Low' | 'Medium' | 'High'`.
  - `Role::label(): string` → `'Agent' | 'Admin'`.
- **Models:**
  - `Ticket`:
    - Remove `'company_id'` from `#[Fillable]` and remove `company(): BelongsTo`.
    - Add `resolvedCompanyId(): ?int`: calls `$this->loadMissing('customer')` and returns `$this->customer?->company_id`.
    - Update `scopeVisibleTo(Builder $query, User $staff): void`:
      - Returns early when `$staff->role === Role::Admin`.
      - For `Role::Agent`:
        ```php
        $companyIds = $staff->companies()->select('companies.id');

        $query->where(function (Builder $q) use ($companyIds): void {
            $q->whereNull('customer_id')
                ->orWhereHas('customer', function (Builder $customerQuery) use ($companyIds): void {
                    $customerQuery->whereNull('company_id')
                        ->orWhereIn('company_id', $companyIds);
                });
        });
        ```
  - `User` implements `Filament\Models\Contracts\FilamentUser`:
    - Add `'is_active'` to `#[Fillable]` and `'is_active' => 'boolean'` to `casts()`; `UserFactory` defaults `'is_active' => true` with an `inactive()` state.
    - `canAccessPanel(Panel $panel): bool` → `$this->is_active && in_array($this->role, [Role::Admin, Role::Agent], true)`.
    - Add `messages(): HasMany` (`hasMany(Message::class)`) and `assignedTickets(): HasMany` (`hasMany(Ticket::class, 'assignee_id')`).
    - Add `scopeEligibleAssigneesFor(Builder $query, ?int $companyId): void`:
      - Always filters `where('is_active', true)`.
      - When `$companyId !== null`, filters `where(fn (Builder $q) => $q->where('role', Role::Admin)->orWhereHas('companies', fn (Builder $cq) => $cq->whereKey($companyId)))`.
  - `Customer`:
    - Add `tickets(): HasMany` (`hasMany(Ticket::class)`).
    - Add `scopeVisibleTo(Builder $query, User $staff): void` (all rows for `Role::Admin`; for `Role::Agent`, `whereNotNull('company_id')->whereIn('company_id', $staff->companies()->select('companies.id'))`).
  - `Company`:
    - Add `tickets(): HasManyThrough` (`hasManyThrough(Ticket::class, Customer::class)`).
- **`TransitionTicketStatus`:**
  - Add `public function allowedTargetsFor(TicketStatus $from): array` returning `list<TicketStatus>` mapped from `allowedTransitions()[$from->value] ?? []`.
- **Policies (`app/Policies/`):**
  - All staff checks in `TicketPolicy`, `CustomerPolicy`, `CompanyPolicy`, `UserPolicy`, and `manage-staff` Gate require `$actor->is_active === true` when `$actor instanceof User`.
  - `TicketPolicy`:
    - `canStaffViewTicket(User $staff, Ticket $ticket)`: returns `false` if `! $staff->is_active`; uses `$companyId = $ticket->resolvedCompanyId()`; returns `true` if `$staff->role === Role::Admin || $companyId === null`; otherwise checks `$staff` membership in `$companyId` (using loaded `companies` relation when present, else `exists()`).
    - Add `update(...) => false`, `delete(...) => false`, `deleteAny(...) => false`. (`TicketResource::canCreate()` also returns `false`).
  - `CustomerPolicy`:
    - `viewAny(User|Customer $actor): bool` → `$actor instanceof User && $actor->is_active`.
    - `view(User|Customer $actor, Customer $customer): bool` → active `Admin` sees all; active `Agent` requires `$customer->company_id !== null` and membership in `$customer->company_id`.
    - `assignCompany(User|Customer $actor, Customer $customer): bool` → `$actor instanceof User && $actor->is_active && $actor->role === Role::Admin`.
    - `create` / `update` / `delete` / `deleteAny` → `false`.
  - `CompanyPolicy`:
    - `viewAny`, `view`, `create`, `update`, `delete` → `$actor instanceof User && $actor->is_active && $actor->role === Role::Admin` (`deleteAny` → `false`).
  - `UserPolicy`:
    - `viewAny`, `view`, `create`, `update` → `$actor instanceof User && $actor->is_active && $actor->role === Role::Admin`.
    - `delete(User|Customer $actor, User $target): bool` → `$actor instanceof User && $actor->is_active && $actor->role === Role::Admin && $actor->id !== $target->id && ! $target->messages()->exists()` (`deleteAny` → `false`).

### 3. Domain Actions (`app/Actions/`)

#### `App\Actions\Tickets\AddStaffMessage`

- **Signature:**
  ```php
  public function execute(
      User $staff,
      Ticket $ticket,
      string $body,
      bool $isInternal = false,
      ?TicketStatus $nextStatus = null,
  ): Message
  ```
- **Behavior (`DB::transaction`):**
  - If `$isInternal && $nextStatus !== null`: throws `InvalidArgumentException('Internal notes cannot transition ticket status.')`.
  - Creates `Message` (`ticket_id => $ticket->id`, `user_id => $staff->id`, `customer_id => null`, `body => trim($body)`, `is_internal => $isInternal`).
  - If `! $isInternal && $nextStatus !== null && $nextStatus !== $ticket->status`: delegates to `$this->transitionTicketStatus->execute($ticket, $nextStatus)`.
  - Otherwise: calls `$ticket->touch()`.
  - Returns `$message`.

#### `App\Actions\Tickets\AssignTicket`

- **Signature:** `public function execute(Ticket $ticket, ?User $assignee): Ticket` + `public function isEligibleAssignee(Ticket $ticket, User $candidate): bool`
- **Behavior (`DB::transaction`):**
  - `isEligibleAssignee` requires `$candidate->is_active === true` and (`$candidate->role === Role::Admin` || `$ticket->resolvedCompanyId() === null` || `$candidate` belongs to `$ticket->resolvedCompanyId()`).
  - Throws `InvalidArgumentException` when `$assignee !== null && ! $this->isEligibleAssignee($ticket, $assignee)`.
  - Updates `$ticket->update(['assignee_id' => $assignee?->id])` and returns `$ticket->refresh()`.

#### `App\Actions\Tickets\UpdateTicketPriority`

- **Signature:** `public function execute(Ticket $ticket, TicketPriority $priority): Ticket`
- **Behavior:** Updates `$ticket->update(['priority' => $priority])` and returns `$ticket->refresh()`.

#### `App\Actions\Customers\AssignCustomerCompany`

- **Signature:** `public function execute(Customer $customer, ?Company $company): Customer`
- **Behavior (`DB::transaction`):**
  - Updates `$customer->update(['company_id' => $company?->id])`.
  - If `$company !== null`: clears `assignee_id => null` on `Ticket::query()->where('customer_id', $customer->id)->whereNotNull('assignee_id')` where `assignee_id` is not in `User::query()->eligibleAssigneesFor($company->id)->select('users.id')`.
  - Returns `$customer->refresh()`.

#### `App\Actions\Tickets\ClaimGuestTicket` (update from Impl 5)

- Remove `'company_id'` write (column dropped).
- When `$ticket->assignee_id !== null` and `$customer->company_id !== null`: if `! User::query()->eligibleAssigneesFor($customer->company_id)->whereKey($ticket->assignee_id)->exists()`, sets `'assignee_id' => null` alongside `'customer_id' => $customer->id` and `'tracking_token' => null`.

#### `App\Actions\Staff\SyncAgentCompanies` & `App\Actions\Staff\SyncCompanyAgents`

- **`SyncAgentCompanies::execute(User $staff, array $companyIds): User` (`DB::transaction`):**
  - If `! $staff->is_active`: clears all `$staff->assignedTickets()->update(['assignee_id' => null])`.
  - If `$staff->role === Role::Admin`: syncs `[]` on `companies()` (Admins have global access without pivot rows).
  - If `$staff->role === Role::Agent`: syncs normalized `$companyIds` on `$staff->companies()` and clears `assignee_id => null` on `Ticket::query()->where('assignee_id', $staff->id)->whereHas('customer', fn (Builder $q) => $q->whereNotNull('company_id')->when($companyIds !== [], fn (Builder $sq) => $sq->whereNotIn('company_id', $companyIds)))`.
  - Returns `$staff->refresh()`.
- **`SyncCompanyAgents::execute(Company $company, array $agentIds): Company` (`DB::transaction`):**
  - Filters `$agentIds` to `User::query()->where('role', Role::Agent)->whereIn('id', $agentIds)->pluck('id')->all()`.
  - Computes `$detachedAgentIds`, runs `$company->users()->sync($validAgentIds)`, and clears `assignee_id => null` on `Ticket::query()->whereIn('assignee_id', $detachedAgentIds)->whereHas('customer', fn (Builder $q) => $q->where('company_id', $company->id))`.
  - Returns `$company->refresh()`.

### 4. Filament v5 Panel & Resources (`app/Providers/Filament/AdminPanelProvider.php` & `app/Filament/`)

*(Builder calls noted below where not explicitly specified by the user.)*

- **Panel configuration (`AdminPanelProvider`):**
  - `id('admin')`, `path('admin')`, `login()`, `authGuard('web')`, brand name `config('app.name', 'Laravel Helpdesk')`.
  - Middleware stack includes a lightweight check (or Filament's `Authenticate` + `canAccessPanel`) ensuring an active session belonging to a user whose `is_active` was flipped to `false` is logged out / receives `403`.
- **Navigation groups / order (Builder call):**
  1. `Tickets` (`TicketResource`, sort 1 — Agent & Admin)
  2. `Customers` (`CustomerResource`, sort 2 — Agent read-only & Admin)
  3. `Companies` (`CompanyResource`, sort 3, group `Administration` — Admin only)
  4. `Staff` (`UserResource`, sort 4, group `Administration` — Admin only)

#### `TicketResource`

- **Eloquent query:** `Ticket::query()->visibleTo($staff)->with(['customer.company', 'assignee'])`, default sort `updated_at` desc.
- **Pages:** `index` (`ListTickets`), `view` (`ViewTicket`). `canCreate()` = `false`.
- **`ListTickets` table:**
  - Columns: `#id`, `subject` (searchable, primary link to `ViewTicket`), `status` badge, `priority` badge, `customer.company.name` (label `'Company'`, placeholder `'Unassigned'`), `requester_name` + `requester_email` description + `'Customer'` / `'Guest'` badge, `assignee.name` (placeholder `'Unassigned'`), `updated_at` (relative, sortable).
  - Filters:
    - Lifecycle group (`Open` via `scopeOpen()`, `All`, `Resolved & Closed` via `scopeClosed()`) + exact `TicketStatus` filter.
    - `TicketPriority` filter.
    - `Company` filter (via `customer.company_id`, options scoped to `$staff->companies` for `Agent`, all `Company` + `'No company'` option for `Admin`).
    - `Assignee` filter (`Assigned to me`, `Unassigned`, or specific active staff).
  - Row actions: `View`, plus quick `Assign to me` (visible when `Gate::forUser($staff)->allows('assign', $record)` and `$record->assignee_id !== $staff->id`, calling `AssignTicket`).
- **`ViewTicket` page:**
  - Eager-loads `$record->loadMissing(['customer.company', 'assignee'])` and loads `$messages = $record->messages()->with(['user', 'customer'])->orderBy('created_at')->orderBy('id')->get()`.
  - **Header workflow actions:**
    - `Assign to me` (`assign` policy, hidden when already assigned to current staff, calls `AssignTicket`).
    - `Assign` (`assign` policy, modal `Select` with options from `User::query()->eligibleAssigneesFor($record->resolvedCompanyId())->orderBy('name')->pluck('name', 'id')`, nullable `'Unassigned'`, calls `AssignTicket`).
    - `Change status` (`transitionStatus` policy, modal `Select` populated from `TransitionTicketStatus::allowedTargetsFor($record->status)`, disabled when empty, calls `TransitionTicketStatus`).
    - `Change priority` (`updatePriority` policy, modal `Select` of `TicketPriority`, calls `UpdateTicketPriority`).
  - **Ticket details section:** displays `subject`, `status` badge, `priority` badge, `company` (`$record->customer?->company?->name ?? 'Unassigned'`), `assignee` (`Unassigned`), `requester_name`, `requester_email`, account type (`Guest` vs linked `Customer`), `created_at`, `updated_at`.
  - **Conversation thread & composer:**
    - Chronological message cards showing author name, role badge (`Support` for public staff reply, `Internal note` with distinct amber/warning styling when `is_internal = true`, `Customer` or `Guest` for requester messages), timestamp, and `whitespace-pre-line` body.
    - Native Filament form on `ViewTicket` (`InteractsWithForms`):
      - Mode selector: `'public'` (*Public reply*, default) vs `'internal'` (*Internal note*).
      - `body` (`Textarea`, `required`, `maxLength(5000)`).
      - `nextStatus` (`Select`, visible only when `'public'`, placeholder `'Keep current status ('.$record->status->label().')'`, options from `TransitionTicketStatus::allowedTargetsFor($record->status)`; pre-selects `TicketStatus::InProgress->value` when current status is `TicketStatus::Open`).
      - Submit handler re-authorizes (`reply` for public, `addInternalNote` for internal, plus `transitionStatus` when `nextStatus` is set), calls `AddStaffMessage`, resets the form, refreshes `$this->record`, and sends a Filament success notification.

#### `CustomerResource`

- **Eloquent query:** `Customer::query()->visibleTo($staff)->with('company')->withCount('tickets')`, default sort `name` asc.
- **Pages:** `index` (`ListCustomers`) — read-only table for `Agent`; `Admin` additionally sees row action `Assign company` (`CustomerPolicy::assignCompany`), opening a modal `Select` of `Company` (nullable `'No company'`) that invokes `AssignCustomerCompany`.
- **Columns & filters:** `name` (searchable), `email` (searchable), `company.name` (`'Unassigned'`), `email_verified_at` (`Verified` / `Unverified` badge), `tickets_count`, `created_at`; filter by `company_id`.

#### `CompanyResource` (Admin only)

- **Eloquent query:** `Company::query()->withCount(['users', 'customers', 'tickets'])`, default sort `name` asc.
- **Pages:** `index` (`ListCompanies`), `create` (`CreateCompany`), `edit` (`EditCompany`).
- **Form:** `name` (`required`, `maxLength(255)`, `unique(ignoreRecord: true)`) + `agentIds` (`Select::make('agentIds')->multiple()`, options from `User::query()->where('role', Role::Agent)->orderBy('name')->pluck('name', 'id')`), hydrated in `mutateFormDataBeforeFill` and persisted via `SyncCompanyAgents` in `afterCreate` / `afterSave`.

#### `UserResource` (`Staff`, Admin only)

- **Eloquent query:** `User::query()->with('companies')->withCount('messages')`, default sort `name` asc.
- **Pages:** `index` (`ListUsers`), `create` (`CreateUser`), `edit` (`EditUser`).
- **Table columns:** `name` (searchable), `email` (searchable), `role` badge, `is_active` badge (`Active` / `Inactive`), `companies.name` tags, `messages_count`.
- **Form:**
  - `name` (`required`, `maxLength(255)`).
  - `email` (`required`, `email`, `maxLength(255)`, normalized via `EmailAddress::normalize()`, `unique(ignoreRecord: true)`).
  - `role` (`Select` of `Role::cases()`, `required`, live-reactive, disabled when editing own record).
  - `is_active` (`Toggle`, default `true`, disabled when editing own record).
  - `password` (`TextInput::make('password')->password()`, required on `create`, nullable on `edit`, `Password::defaults()`, dehydrated only when filled).
  - `companyIds` (`Select::make('companyIds')->multiple()`, options from `Company::query()->orderBy('name')->pluck('name', 'id')`, visible when `role === Role::Agent`), persisted via `SyncAgentCompanies` after create/save (which also clears open ticket assignments when `is_active` is turned off or companies/role change).
- **Self-protection & deletion:** Server-side guard prevents an Admin from deactivating or demoting their own record (`$record->id === auth()->id()`). Delete action is authorized by `UserPolicy::delete` (hidden/forbidden for self and for any user with authored `messages`; UI helper tooltip or disabled state explains deactivation via `is_active` for staff with message history).

### 5. Canonical Plan Sync (`docs/plans/helpdesk.md`)

- Update § B.2 / § B.5 / § B.6 notes where `tickets.company_id` was previously referenced to reflect normalized `Ticket → Customer → Company` ownership, `users.is_active`, the 4 Filament v5 resources, and link to the Impl 6 plan.

### 6. What Is Left to the Builder / Implementation Plan

- Exact Filament v5 Heroicon choices, badge color mappings (`TicketStatus`, `TicketPriority`, `Role`), and modular helper class names under `app/Filament/Resources/*`.
- Slice decomposition:
  - **Slice 6a:** Schema normalization (`drop_company_id_from_tickets_table` + `add_is_active_to_users_table`), update `Ticket` / `Company` / `Customer` / `User` models, `TicketPolicy`, `CreateGuestTicket`, `CreateCustomerTicket`, `ClaimGuestTicket`, `TicketFactory`, `DatabaseSeeder`, and existing tests.
  - **Slice 6b:** Install `filament/filament: ^5.0`, configure `AdminPanelProvider` (`/admin`, `web` guard), `User implements FilamentUser` (`is_active` check), guard-isolation & panel-access Pest tests.
  - **Slice 6c:** Domain Actions (`AddStaffMessage`, `AssignTicket`, `UpdateTicketPriority`, `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents`), `TransitionTicketStatus::allowedTargetsFor()`, Enum labels, and Policies (`CustomerPolicy`, `CompanyPolicy`, `UserPolicy`) + Pest tests.
  - **Slice 6d:** `TicketResource` (`ListTickets` filters/columns/quick assign + `ViewTicket` metadata, workflow header actions, thread rendering with internal notes, and public/internal message + status composer) + Filament Pest tests.
  - **Slice 6e:** `CustomerResource` (Agent read-only company scope + Admin `Assign company`), `CompanyResource`, and `UserResource` (`Staff` with `is_active` & message-safe delete) + Filament Pest tests, `docs/plans/helpdesk.md` sync, and full `make test && make qa`.
