# Impl 6 — Company Panel (Filament) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Normalize company ownership to `Ticket → Customer → Company`, add `users.is_active` staff offboarding, and deliver the Filament v5 staff panel at `/admin` (`Tickets` workflow queue & thread/reply page, read-only/admin `Customers`, Admin `Companies`, and Admin `Staff`) across slices 6a–6e.

**Architecture:** Drop `tickets.company_id` so a ticket's company derives strictly from `$ticket->customer?->company`, gate `/admin` on the `web` guard via `User implements FilamentUser` + active-user middleware, encapsulate all mutations in transactional `app/Actions/` classes (`AddStaffMessage`, `AssignTicket`, `UpdateTicketPriority`, `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents`), and build modular Filament v5 resources (`TicketResource` with `ListTickets` + `ViewTicket` and no raw `EditTicket`, `CustomerResource`, `CompanyResource`, `UserResource`) authorized via Laravel Policies.

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.4`), Filament v5 (`^5.0`), Pest 5, Laravel Pint, Larastan (level 5), PHPMD (`make qa`, `make test`).

**Spec:** [`docs/superpowers/specs/2026-12-23-impl-6-filament-panel-design.md`](../specs/2026-12-23-impl-6-filament-panel-design.md)

## Global Constraints

- Framework & runtime: Laravel 13 (`^13.17`), Livewire 4 (`^4.4`), and Filament v5 (`^5.0`) on PHP 8.5-fpm via Makefile wrappers (`make test`, `make qa`, `make artisan cmd="..."`, `make composer cmd="..."`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Pause after each slice/task, summarize changes and verification output, and wait for explicit user OK before starting the next slice.
- Normalized company rule: `tickets.company_id` is removed; company membership lives exclusively on `Customer` (`$ticket->resolvedCompanyId()` returns `$ticket->customer?->company_id`).
- Active staff rule: `users.is_active` (`boolean`, default `true`) is required for `/admin` login, mid-session `/admin` access, policy abilities, `manage-staff` Gate, and ticket assignee eligibility.
- Hard `DELETE` on `User` is forbidden for self (`$actor->id === $target->id`) and for any staff user with authored messages (`$target->messages()->exists()`). No UI deletion for `Tickets`, `Messages`, or `Customers` in MVP.
- Keep `Model::preventLazyLoading()` active and green in `local`/`testing` by eager-loading relations in resource `getEloquentQuery()` and `ViewTicket`.
- Decompose Filament tables, schemas, and header actions into dedicated classes under `app/Filament/Resources/<Plural>/...` so every class in `app/` passes `make qa` (Pint, PHPStan level 5, PHPMD including `CouplingBetweenObjects` ≤ 13) without silencing rules.
- Repo surface (code, routes, UI copy, comments, docs) is English.

## Review Focus

1. **Mid-session staff deactivation (`is_active` flipped to `false` while authenticated on `web`):** Visiting `/admin` or submitting a Filament action with an existing session for a deactivated `User` must immediately log out / deny access with `403` or redirect to `/admin/login`, while leaving `/login` and `/portal` customer redirects untouched (pinned in Task 2).
2. **Orphaned `tickets.assignee_id` across every company, role, and activity transition:** Claiming an assigned guest ticket into a company customer (`ClaimGuestTicket`), changing a customer's company (`AssignCustomerCompany`), detaching an agent via `Staff` or `Companies` (`SyncAgentCompanies` / `SyncCompanyAgents`), demoting `Admin` → `Agent`, or deactivating a `User` must clear incompatible `assignee_id` values while preserving active `Admin` assignees (pinned in Task 1, Task 3, and Task 5).
3. **Preserving historical `Support` authorship against `messages.user_id` `nullOnDelete()`:** `UserPolicy::delete` and `UserResource` must block deleting any `User` who has authored messages (as well as self-delete, self-demotion, and self-deactivation) so support replies never lose `user_id` and turn into guest messages (pinned in Task 3 and Task 5).
4. **Cross-company isolation & internal-note status safety:** An `Agent` must not see tickets of other companies' customers or unassigned (`company_id = null`) customers in `CustomerResource`, must get `403` on `ViewTicket` for another company's ticket, and posting an `Internal note` must never transition ticket status even if `nextStatus` is supplied in form state (pinned in Task 3, Task 4, and Task 5).
5. **Eager-loading (`preventLazyLoading()`) & PHPMD `CouplingBetweenObjects` compliance:** Rendering `ListTickets`, `ViewTicket` (with guest, customer, public support, and internal note messages), `ListCustomers`, `ListCompanies`, and `ListUsers` must execute with zero lazy-loading exceptions and zero PHPMD/PHPStan/Pint violations (pinned across Tasks 2–5).

## File Map

| Path | Responsibility |
|------|----------------|
| `database/migrations/2026_12_23_130000_drop_company_id_from_tickets_table.php` | Drop `tickets.company_id` FK & column (with backfill `down()`) |
| `database/migrations/2026_12_23_130100_add_is_active_to_users_table.php` | Add `users.is_active` boolean (`default(true)`) |
| `app/Enums/TicketPriority.php`, `app/Enums/Role.php` | Add `label(): string` helpers |
| `app/Models/Ticket.php` | Remove `company_id`/`company()`, add `resolvedCompanyId(): ?int`, update `scopeVisibleTo()` via `customer` |
| `app/Models/Company.php` | Add `tickets(): HasManyThrough` (`Ticket` through `Customer`) |
| `app/Models/Customer.php` | Add `tickets(): HasMany` and `scopeVisibleTo(Builder $query, User $staff)` |
| `app/Models/User.php` | `is_active` cast/fillable, `FilamentUser`, `messages()`, `assignedTickets()`, `scopeEligibleAssigneesFor()` |
| `app/Http/Middleware/EnsureActiveStaffUser.php` | Enforce `user->is_active` on authenticated Filament panel requests |
| `app/Providers/Filament/AdminPanelProvider.php` | Configure `/admin` panel on `web` guard |
| `app/Actions/Tickets/TransitionTicketStatus.php` | Add `allowedTargetsFor(TicketStatus $from): array` |
| `app/Actions/Tickets/AddStaffMessage.php` | Transactional public reply / internal note + optional status transition |
| `app/Actions/Tickets/AssignTicket.php` | Eligibility-validated ticket assignment / unassignment |
| `app/Actions/Tickets/UpdateTicketPriority.php` | Priority update action |
| `app/Actions/Customers/AssignCustomerCompany.php` | Update `customer.company_id` + clear incompatible ticket `assignee_id` |
| `app/Actions/Staff/SyncAgentCompanies.php` | Sync staff `companies` + clear incompatible/inactive ticket `assignee_id` |
| `app/Actions/Staff/SyncCompanyAgents.php` | Sync company `agents` + clear detached agent ticket `assignee_id` |
| `app/Policies/{TicketPolicy,CustomerPolicy,CompanyPolicy,UserPolicy}.php` | Active-staff & company-scoped authorization for all 4 resources |
| `app/Filament/Resources/Tickets/**` + Blade view | `TicketResource`, `TicketsTable`, `TicketInfolist`, `TicketHeaderActions`, `ListTickets`, `ViewTicket` |
| `app/Filament/Resources/Customers/**` | `CustomerResource`, `CustomersTable`, `ListCustomers` (`Assign company` action) |
| `app/Filament/Resources/Companies/**` | `CompanyResource`, `CompanyForm`, `CompaniesTable`, `List/Create/EditCompany` |
| `app/Filament/Resources/Users/**` | `UserResource` (`Staff`), `UserForm`, `UsersTable`, `List/Create/EditUser` |
| `docs/plans/helpdesk.md` | Sync normalized `Ticket → Customer → Company` & Impl 6 summary |

---

### Task 1: Slice 6a — Normalize `Ticket → Customer → Company` and add `users.is_active`

**Files:**
- Create: `database/migrations/2026_12_23_130000_drop_company_id_from_tickets_table.php`
- Create: `database/migrations/2026_12_23_130100_add_is_active_to_users_table.php`
- Modify: `app/Enums/TicketPriority.php`, `app/Enums/Role.php`
- Modify: `app/Models/Ticket.php`, `app/Models/Company.php`, `app/Models/Customer.php`, `app/Models/User.php`
- Modify: `app/Providers/AppServiceProvider.php`, `app/Policies/TicketPolicy.php`
- Modify: `app/Actions/Tickets/CreateGuestTicket.php`, `app/Actions/Tickets/CreateCustomerTicket.php`, `app/Actions/Tickets/ClaimGuestTicket.php`
- Modify: `database/factories/TicketFactory.php`, `database/factories/UserFactory.php`, `database/seeders/DatabaseSeeder.php`
- Modify: `tests/Feature/Domain/TicketVisibilityTest.php`, `tests/Feature/Domain/DatabaseSeederTest.php`, `tests/Feature/Auth/AuthorizationPoliciesTest.php`, `tests/Feature/Guest/CreateGuestTicketTest.php`, `tests/Feature/Portal/CustomerTicketActionsTest.php`, `tests/Feature/Portal/CreateCustomerTicketPortalTest.php`, `tests/Feature/Portal/ClaimGuestTicketPortalTest.php`
- Create: `tests/Feature/Domain/NormalizedCompanyAndActiveStaffTest.php`

**Interfaces:**
- Produces:
  - `TicketPriority::label(): string` (`'Low' | 'Medium' | 'High'`), `Role::label(): string` (`'Agent' | 'Admin'`)
  - `Ticket::resolvedCompanyId(): ?int`
  - `Ticket::scopeVisibleTo(Builder $query, User $staff): void`
  - `Company::tickets(): HasManyThrough`
  - `Customer::tickets(): HasMany`, `Customer::scopeVisibleTo(Builder $query, User $staff): void`
  - `User::$is_active` (`bool`), `User::messages(): HasMany`, `User::assignedTickets(): HasMany`, `User::scopeEligibleAssigneesFor(Builder $query, ?int $companyId): void`, `UserFactory::inactive(): static`

- [x] **Step 1: Write `tests/Feature/Domain/NormalizedCompanyAndActiveStaffTest.php` and update `company_id` references in existing tests**

Create `tests/Feature/Domain/NormalizedCompanyAndActiveStaffTest.php`:

```php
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
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);
    $unassignedCustomer = Customer::factory()->create(['company_id' => null]);

    $ticketA = Ticket::factory()->create(['customer_id' => $customerA->id]);

    expect(Customer::query()->visibleTo($activeAdmin)->count())->toBe(3)
        ->and(Customer::query()->visibleTo($agentA)->pluck('id')->all())->toBe([$customerA->id])
        ->and(User::query()->eligibleAssigneesFor($companyA->id)->pluck('id')->all())
        ->toEqualCanonicalizing([$activeAdmin->id, $agentA->id])
        ->and(User::query()->eligibleAssigneesFor(null)->pluck('id')->all())
        ->toEqualCanonicalizing([$activeAdmin->id, $agentA->id, $agentB->id])
        ->and($inactiveAdmin->can('view', $ticketA))->toBeFalse()
        ->and($inactiveAgentA->can('view', $ticketA))->toBeFalse()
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
```

Update the 7 existing test files that passed `'company_id'` directly to `Ticket::factory()` or asserted `$ticket->company_id`:
- `tests/Feature/Domain/TicketVisibilityTest.php` and `tests/Feature/Auth/AuthorizationPoliciesTest.php`: create `Customer::factory()->create(['company_id' => $company->id])` and pass `'customer_id' => $customer->id` to `Ticket::factory()->create(...)` (company-less tickets use `Ticket::factory()->create(['customer_id' => null])` and `Customer::factory()->create(['company_id' => null])`).
- `tests/Feature/Domain/DatabaseSeederTest.php`: assert `Ticket::query()->whereHas('customer', fn ($q) => $q->whereNotNull('company_id'))->count() > 0` and `Ticket::query()->whereNull('customer_id')->count() > 0`.
- `tests/Feature/Guest/CreateGuestTicketTest.php`: assert `$ticket->resolvedCompanyId()->toBeNull()` instead of `$ticket->company_id`.
- `tests/Feature/Portal/CustomerTicketActionsTest.php`, `CreateCustomerTicketPortalTest.php`, `ClaimGuestTicketPortalTest.php`: replace `$ticket->company_id` assertions with `$ticket->resolvedCompanyId()` (and remove the obsolete Impl 5 test `'prioritizes customer company_id over guest ticket company_id...'` since guest tickets no longer carry `company_id`).

- [x] **Step 2: Run tests to verify they fail**

Run: `make artisan cmd="test --filter=NormalizedCompanyAndActiveStaffTest"`  
Expected: FAIL (`Schema::hasColumn('tickets', 'company_id')` is still `true` and `resolvedCompanyId()` does not exist).

- [x] **Step 3: Implement migrations, model relations/scopes, enum labels, `TicketPolicy`, and factory/seeder/action updates**

- Create `2026_12_23_130000_drop_company_id_from_tickets_table.php` (`$table->dropConstrainedForeignId('company_id')` in `up()`; re-add nullable constrained `company_id` with `nullOnDelete()` and backfill from `customers.company_id` in `down()`).
- Create `2026_12_23_130100_add_is_active_to_users_table.php` (`$table->boolean('is_active')->default(true)->after('role')` in `up()`; `dropColumn('is_active')` in `down()`).
- Add `label(): string` to `TicketPriority` and `Role`.
- Update `Ticket`, `Company`, `Customer`, `User`, `AppServiceProvider`, `TicketPolicy`, `CreateGuestTicket`, `CreateCustomerTicket`, `ClaimGuestTicket`, `TicketFactory`, `UserFactory`, and `DatabaseSeeder` per Spec § 2 & § 3, then run `make artisan cmd="migrate"` on the dev database.

- [x] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 6a changes and verification output. Wait for user OK before Task 2.

---

### Task 2: Slice 6b — Install Filament v5, configure `/admin` panel (`web` guard), and enforce active-staff access & guard isolation

**Files:**
- Modify: `composer.json`, `composer.lock`
- Modify: `bootstrap/providers.php`
- Create: `app/Providers/Filament/AdminPanelProvider.php`
- Create: `app/Http/Middleware/EnsureActiveStaffUser.php`
- Modify: `app/Models/User.php`
- Create: `tests/Feature/Filament/PanelAccessAndGuardIsolationTest.php`

**Interfaces:**
- Consumes: `User::$is_active`, `User::$role` (Task 1)
- Produces:
  - `User implements Filament\Models\Contracts\FilamentUser` (`canAccessPanel(Panel $panel): bool`)
  - `AdminPanelProvider` (`id: 'admin'`, `path: 'admin'`, `authGuard: 'web'`, `login()`, `EnsureActiveStaffUser` in `authMiddleware`)

- [ ] **Step 1: Install `filament/filament:^5.0` and publish Filament assets**

Run: `make composer cmd="require filament/filament:^5.0 -W" && make artisan cmd="filament:assets"`  
Expected: Composer installs Filament v5 cleanly on Laravel 13 + Livewire 4 and publishes panel assets.

- [ ] **Step 2: Write the failing test in `tests/Feature/Filament/PanelAccessAndGuardIsolationTest.php`**

```php
<?php

use App\Models\Customer;
use App\Models\User;

it('redirects unauthenticated /admin requests to /admin/login while keeping /portal redirecting to customer /login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/portal')->assertRedirect(route('login'));
    $this->get('/admin/login')->assertOk();
});

it('allows active admin and agent into /admin and blocks customers while keeping web and customer guards isolated', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->agent()->create();
    $customer = Customer::factory()->create();

    $this->actingAs($customer, 'customer')
        ->get('/admin')
        ->assertRedirect('/admin/login');

    $this->actingAs($admin, 'web')
        ->get('/admin')
        ->assertOk();

    expect(auth('customer')->check())->toBeFalse();

    $this->actingAs($agent, 'web')
        ->get('/admin')
        ->assertOk();
});

it('denies panel access and invalidates mid-session access when a staff user is inactive', function () {
    $inactive = User::factory()->agent()->inactive()->create();

    $this->actingAs($inactive, 'web')
        ->get('/admin')
        ->assertRedirect('/admin/login');

    expect(auth('web')->check())->toBeFalse();
});
```

- [ ] **Step 3: Run test to verify it fails**

Run: `make artisan cmd="test --filter=PanelAccessAndGuardIsolationTest"`  
Expected: FAIL (`/admin` returns `404` before `AdminPanelProvider` is registered).

- [ ] **Step 4: Implement `User::canAccessPanel()`, `EnsureActiveStaffUser`, and `AdminPanelProvider`**

- Implement `FilamentUser` on `App\Models\User`: `canAccessPanel(Panel $panel): bool` returns `$this->is_active && in_array($this->role, [Role::Admin, Role::Agent], true)`.
- Create `app/Http/Middleware/EnsureActiveStaffUser.php`: if `$user = Auth::guard('web')->user()` is an instance of `User` and `! $user->is_active`, call `Auth::guard('web')->logout()`, `$request->session()->invalidate()`, `$request->session()->regenerateToken()`, and redirect to `Filament::getLoginUrl()`.
- Create `app/Providers/Filament/AdminPanelProvider.php` and register it in `bootstrap/providers.php`: configure `id('admin')`, `path('admin')`, `login()`, `authGuard('web')`, `brandName(fn (): string => (string) config('app.name', 'Laravel Helpdesk'))`, resource/page discovery under `app/Filament/`, standard Filament web middlewares, and `authMiddleware([Authenticate::class, EnsureActiveStaffUser::class])`.

- [ ] **Step 5: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 6: Checkpoint — stop for user review and optional commit**

Summarize Slice 6b changes and verification output. Wait for user OK before Task 3.

---

### Task 3: Slice 6c — Staff workflow Actions and resource Policies (`CustomerPolicy`, `CompanyPolicy`, `UserPolicy`)

**Files:**
- Modify: `app/Actions/Tickets/TransitionTicketStatus.php`
- Create: `app/Actions/Tickets/AddStaffMessage.php`
- Create: `app/Actions/Tickets/AssignTicket.php`
- Create: `app/Actions/Tickets/UpdateTicketPriority.php`
- Create: `app/Actions/Customers/AssignCustomerCompany.php`
- Create: `app/Actions/Staff/SyncAgentCompanies.php`
- Create: `app/Actions/Staff/SyncCompanyAgents.php`
- Create: `app/Policies/CustomerPolicy.php`
- Create: `app/Policies/CompanyPolicy.php`
- Create: `app/Policies/UserPolicy.php`
- Create: `tests/Feature/Filament/StaffWorkflowActionsAndPoliciesTest.php`

**Interfaces:**
- Consumes: `Ticket::resolvedCompanyId()`, `User::scopeEligibleAssigneesFor()`, `TransitionTicketStatus` (Task 1)
- Produces:
  - `TransitionTicketStatus::allowedTargetsFor(TicketStatus $from): array` (`list<TicketStatus>`)
  - `AddStaffMessage::execute(User $staff, Ticket $ticket, string $body, bool $isInternal = false, ?TicketStatus $nextStatus = null): Message`
  - `AssignTicket::execute(Ticket $ticket, ?User $assignee): Ticket` + `isEligibleAssignee(Ticket $ticket, User $candidate): bool`
  - `UpdateTicketPriority::execute(Ticket $ticket, TicketPriority $priority): Ticket`
  - `AssignCustomerCompany::execute(Customer $customer, ?Company $company): Customer`
  - `SyncAgentCompanies::execute(User $staff, array $companyIds): User`
  - `SyncCompanyAgents::execute(Company $company, array $agentIds): Company`
  - `CustomerPolicy`, `CompanyPolicy`, `UserPolicy`

- [ ] **Step 1: Write the failing test in `tests/Feature/Filament/StaffWorkflowActionsAndPoliciesTest.php`**

```php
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

    // Admin assignee survives customer company change while active
    $assign->execute($ticket->fresh(), $admin);
    app(AssignCustomerCompany::class)->execute($customer->fresh(), $companyA);
    expect($ticket->fresh()->assignee_id)->toBe($admin->id);
});

it('enforces CustomerPolicy, CompanyPolicy, and message-safe UserPolicy rules', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $admin = User::factory()->admin()->create();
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
        ->and($agentA->can('viewAny', Company::class))->toBeFalse()
        ->and($admin->can('create', Company::class))->toBeTrue()
        ->and($agentA->can('viewAny', User::class))->toBeFalse()
        ->and($admin->can('delete', $admin))->toBeFalse()
        ->and($admin->can('delete', $authorStaff))->toBeFalse()
        ->and($admin->can('delete', $freshStaff))->toBeTrue()
        ->and($admin->role)->toBe(Role::Admin);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=StaffWorkflowActionsAndPoliciesTest"`  
Expected: FAIL (`TransitionTicketStatus::allowedTargetsFor` / `AddStaffMessage` undefined).

- [ ] **Step 3: Implement `TransitionTicketStatus::allowedTargetsFor()`, the 6 Actions, and the 3 Policies**

Implement `TransitionTicketStatus::allowedTargetsFor()`, `AddStaffMessage`, `AssignTicket`, `UpdateTicketPriority`, `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents`, `CustomerPolicy`, `CompanyPolicy`, and `UserPolicy` per Spec § 2 & § 3.

- [ ] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 6c changes and verification output. Wait for user OK before Task 4.

---

### Task 4: Slice 6d — `TicketResource` (`ListTickets` queue & filters + `ViewTicket` thread, internal notes, composer, and workflow header actions)

**Files:**
- Create: `app/Filament/Resources/Tickets/TicketResource.php`
- Create: `app/Filament/Resources/Tickets/Tables/TicketsTable.php`
- Create: `app/Filament/Resources/Tickets/Schemas/TicketInfolist.php`
- Create: `app/Filament/Resources/Tickets/Actions/TicketHeaderActions.php`
- Create: `app/Filament/Resources/Tickets/Pages/ListTickets.php`
- Create: `app/Filament/Resources/Tickets/Pages/ViewTicket.php`
- Create: `resources/views/filament/resources/tickets/pages/view-ticket.blade.php`
- Create: `tests/Feature/Filament/TicketResourceTest.php`

**Interfaces:**
- Consumes: `AddStaffMessage`, `AssignTicket`, `UpdateTicketPriority`, `TransitionTicketStatus::allowedTargetsFor()`, `TicketPolicy` (Tasks 1–3)
- Produces:
  - `TicketResource` (`/admin/tickets`, `/admin/tickets/{record}`)
  - `ListTickets` (company-scoped queue, filters, quick `assignToMe` table action)
  - `ViewTicket` (header actions `assignToMe`, `assign`, `changeStatus`, `changePriority` + message thread + `submitMessage` composer)

- [ ] **Step 1: Write the failing test in `tests/Feature/Filament/TicketResourceTest.php`**

```php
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

it('scopes ListTickets to the agents companies plus company-less tickets and forbids viewing another companys ticket', function () {
    $companyA = Company::factory()->create(['name' => 'Alpha Co']);
    $companyB = Company::factory()->create(['name' => 'Beta Co']);

    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);

    $ticketA = Ticket::factory()->create(['customer_id' => $customerA->id, 'subject' => 'Alpha VPN issue']);
    $ticketB = Ticket::factory()->create(['customer_id' => $customerB->id, 'subject' => 'Beta billing secret']);
    $guestTicket = Ticket::factory()->create(['customer_id' => null, 'subject' => 'Public guest inquiry']);

    $this->actingAs($agentA, 'web');

    Livewire::test(ListTickets::class)
        ->assertCanSeeTableRecords([$ticketA, $guestTicket])
        ->assertCanNotSeeTableRecords([$ticketB]);

    $this->get("/admin/tickets/{$ticketB->id}")->assertForbidden();
    $this->get("/admin/tickets/{$ticketA->id}")->assertOk();
});

it('executes header workflow actions for assignment, status transition, and priority on ViewTicket', function () {
    $company = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $agent->companies()->attach($company);
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'status' => TicketStatus::Open,
        'priority' => TicketPriority::Medium,
    ]);

    $this->actingAs($agent, 'web');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('assignToMe')
        ->callAction('changePriority', ['priority' => TicketPriority::High->value])
        ->callAction('changeStatus', ['status' => TicketStatus::InProgress->value])
        ->assertHasNoActionErrors();

    $fresh = $ticket->fresh();
    expect($fresh->assignee_id)->toBe($agent->id)
        ->and($fresh->priority)->toBe(TicketPriority::High)
        ->and($fresh->status)->toBe(TicketStatus::InProgress);
});

it('renders public and internal messages and posts internal notes or status-transitioning public replies from ViewTicket', function () {
    $company = Company::factory()->create();
    $agent = User::factory()->agent()->create(['name' => 'Dana Agent']);
    $agent->companies()->attach($company);
    $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => ' Evan Client']);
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
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=TicketResourceTest"`  
Expected: FAIL (`Class "App\Filament\Resources\Tickets\Pages\ListTickets" not found`).

- [ ] **Step 3: Implement modular `TicketResource`, `TicketsTable`, `TicketInfolist`, `TicketHeaderActions`, `ListTickets`, and `ViewTicket`**

- Split responsibilities across `TicketResource`, `TicketsTable`, `TicketInfolist`, `TicketHeaderActions`, `ListTickets`, and `ViewTicket` (+ `resources/views/filament/resources/tickets/pages/view-ticket.blade.php`) so each class stays small and under PHPMD's 13-dependency `CouplingBetweenObjects` limit.
- Eager-load `['customer.company', 'assignee']` in `TicketResource::getEloquentQuery()` and `['user', 'customer']` on `$record->messages()` in `ViewTicket`.
- In `ViewTicket::submitMessage(AddStaffMessage $addStaffMessage)`: re-authorize (`addInternalNote` when `$mode === 'internal'`, else `reply`; plus `transitionStatus` if `$nextStatus !== null`), force `$nextStatus = null` whenever `$mode === 'internal'`, call `$addStaffMessage->execute(...)`, reset/refill composer state (defaulting `nextStatus` to `InProgress` only while ticket status is `Open`), refresh `$this->record`, and send a Filament success notification.

- [ ] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 6d changes and verification output. Wait for user OK before Task 5.

---

### Task 5: Slice 6e — `CustomerResource`, `CompanyResource`, `UserResource` (`Staff`), and canonical plan sync

**Files:**
- Create: `app/Filament/Resources/Customers/CustomerResource.php`
- Create: `app/Filament/Resources/Customers/Tables/CustomersTable.php`
- Create: `app/Filament/Resources/Customers/Pages/ListCustomers.php`
- Create: `app/Filament/Resources/Companies/CompanyResource.php`
- Create: `app/Filament/Resources/Companies/Schemas/CompanyForm.php`
- Create: `app/Filament/Resources/Companies/Tables/CompaniesTable.php`
- Create: `app/Filament/Resources/Companies/Pages/{ListCompanies,CreateCompany,EditCompany}.php`
- Create: `app/Filament/Resources/Users/UserResource.php`
- Create: `app/Filament/Resources/Users/Schemas/UserForm.php`
- Create: `app/Filament/Resources/Users/Tables/UsersTable.php`
- Create: `app/Filament/Resources/Users/Pages/{ListUsers,CreateUser,EditUser}.php`
- Modify: `docs/plans/helpdesk.md`
- Create: `tests/Feature/Filament/CustomerCompanyStaffResourcesTest.php`

**Interfaces:**
- Consumes: `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents`, `CustomerPolicy`, `CompanyPolicy`, `UserPolicy` (Tasks 1–3)
- Produces:
  - `CustomerResource` (`/admin/customers`, read-only for `Agent` scoped to own companies; `assignCompany` table action for `Admin`)
  - `CompanyResource` (`/admin/companies`, Admin-only CRUD + `agentIds` sync)
  - `UserResource` (`/admin/users`, `Staff` label, Admin-only CRUD + `is_active` + `companyIds` sync + self-protection & message-safe delete)

- [ ] **Step 1: Write the failing test in `tests/Feature/Filament/CustomerCompanyStaffResourcesTest.php`**

```php
<?php

use App\Enums\Role;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Livewire\Livewire;

it('shows agents a read-only list of only their companies customers and forbids Companies and Staff resources', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);
    $unassigned = Customer::factory()->create(['company_id' => null]);

    $this->actingAs($agentA, 'web');

    Livewire::test(ListCustomers::class)
        ->assertCanSeeTableRecords([$customerA])
        ->assertCanNotSeeTableRecords([$customerB, $unassigned])
        ->assertTableActionHidden('assignCompany', $customerA);

    $this->get('/admin/companies')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();
});

it('lets admin assign a customer company in Customers and clears incompatible ticket assignees', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $admin = User::factory()->admin()->create();
    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);

    $customer = Customer::factory()->create(['company_id' => $companyA->id]);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'assignee_id' => $agentA->id,
    ]);

    $this->actingAs($admin, 'web');

    Livewire::test(ListCustomers::class)
        ->callTableAction('assignCompany', $customer, ['company_id' => $companyB->id])
        ->assertHasNoTableActionErrors();

    expect($customer->fresh()->company_id)->toBe($companyB->id)
        ->and($ticket->fresh()->assignee_id)->toBeNull();
});

it('lets admin manage companies and staff, clears assignees on detachment or deactivation, and blocks deleting staff with messages or self', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->agent()->create();
    $authorAgent = User::factory()->agent()->create();

    $this->actingAs($admin, 'web');

    Livewire::test(CreateCompany::class)
        ->fillForm([
            'name' => 'Orbit Ops',
            'agentIds' => [$agent->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $company = Company::query()->where('name', 'Orbit Ops')->sole();
    expect($company->users()->pluck('users.id')->all())->toBe([$agent->id]);

    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id, 'assignee_id' => $agent->id]);
    Message::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $authorAgent->id]);

    // Detach agent from company via EditCompany -> clears ticket assignee
    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm([
            'name' => 'Orbit Ops',
            'agentIds' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->assignee_id)->toBeNull();

    // Create new staff agent assigned to company, assign ticket, then deactivate -> clears assignee
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'New Support',
            'email' => '  NEW.SUPPORT@Example.com ',
            'role' => Role::Agent->value,
            'is_active' => true,
            'password' => 'Password123!',
            'companyIds' => [$company->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $newAgent = User::query()->where('email', 'new.support@example.com')->sole();
    $ticket->update(['assignee_id' => $newAgent->id]);

    Livewire::test(EditUser::class, ['record' => $newAgent->getRouteKey()])
        ->fillForm([
            'name' => 'New Support',
            'email' => 'new.support@example.com',
            'role' => Role::Agent->value,
            'is_active' => false,
            'companyIds' => [$company->id],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($newAgent->fresh()->is_active)->toBeFalse()
        ->and($ticket->fresh()->assignee_id)->toBeNull();

    // Self-protection: admin cannot deactivate or demote their own account even if submitted
    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->fillForm([
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => Role::Agent->value,
            'is_active' => false,
        ])
        ->call('save');

    expect($admin->fresh()->role)->toBe(Role::Admin)
        ->and($admin->fresh()->is_active)->toBeTrue();

    // Delete rules: hidden/blocked for self and staff with messages, allowed for message-less staff
    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('delete', $admin)
        ->assertTableActionHidden('delete', $authorAgent)
        ->callTableAction('delete', $newAgent);

    expect(User::query()->whereKey($newAgent->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($authorAgent->id)->exists())->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CustomerCompanyStaffResourcesTest"`  
Expected: FAIL (`Class "App\Filament\Resources\Customers\Pages\ListCustomers" not found`).

- [ ] **Step 3: Implement `CustomerResource`, `CompanyResource`, `UserResource`, and sync `docs/plans/helpdesk.md`**

- Implement modular `CustomerResource` (`CustomersTable`, `ListCustomers` with `assignCompany` table action calling `AssignCustomerCompany`).
- Implement modular `CompanyResource` (`CompanyForm`, `CompaniesTable`, `ListCompanies`, `CreateCompany`, `EditCompany` calling `SyncCompanyAgents`).
- Implement modular `UserResource` (`Staff` navigation label, `UserForm`, `UsersTable`, `ListUsers`, `CreateUser`, `EditUser` normalizing `email`, protecting self `role` / `is_active` / `delete`, calling `SyncAgentCompanies`, and hiding/authorizing `DeleteAction` via `UserPolicy::delete`).
- Update `docs/plans/helpdesk.md` (§ B.2, § B.5, § B.6) to document normalized `Ticket → Customer → Company` ownership, `users.is_active`, the 4 Filament v5 resources, and link to `docs/superpowers/plans/2026-12-23-impl-6-filament-panel.md`.

- [ ] **Step 4: Run full test suite and QA gate**

Run: `make test && make qa`  
Expected: PASS (full Pest suite green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Final checkpoint — stop for user review and optional commit**

Summarize Slice 6e and overall Impl 6 completion (followed by final code review and manual browser check notes). Wait for user OK.
