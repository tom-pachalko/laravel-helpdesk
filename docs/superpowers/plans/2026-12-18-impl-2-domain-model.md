# Impl 2 — Domain model Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver the helpdesk domain schema (companies, staff users, customers, tickets, messages, attachments, ticket_events), Eloquent models/scopes/enums, `preventLazyLoading` in local/testing, Status Transition Action with allow-list + reopen, factories, and a demo seeder — split as slices 2a–2e.

**Architecture:** Separate authenticatable identities (`customers` vs staff `users`). Tickets may have nullable `company_id` (company-less visible to all agents). Status changes go through a single Action with an allow-list map; `ticket_events` table exists but is not written yet. Policies, dual auth guards wiring, Livewire, and Filament stay out of this plan.

**Tech Stack:** Laravel (current in repo), PHP 8.5 (Docker), Eloquent, Pest, Redis already configured (unused by domain here), Make wrappers (`make test`, `make artisan`, `make pint`).

**Spec:** [`docs/superpowers/specs/2026-12-18-impl-2-domain-model-design.md`](../specs/2026-12-18-impl-2-domain-model-design.md)

## Global Constraints

- Agent does **not** run git. Steps say “User may commit” only.
- Prefer `make test`, `make artisan cmd="…"`, `make pint-fix` inside the running stack. Ask before `migrate:fresh` / `down -v`.
- No Filament, Livewire portals, Policies, mail, or attachment upload/download in this plan.
- No writing rows to `ticket_events` (schema only).
- Customers never share the `users` table with staff.
- Do not name other personal projects in committed docs.
- TDD for domain behavior (scopes, status transitions). Migrations/models follow failing tests where practical.
- Follow existing Laravel 12 attribute style on models (`#[Fillable]`, `#[Hidden]`) where already used on `User`.

## File map (end state)

| Path | Responsibility |
|------|----------------|
| `app/Enums/Role.php` | Staff roles: agent, admin |
| `app/Enums/TicketStatus.php` | Ticket workflow statuses |
| `app/Enums/TicketPriority.php` | Ticket priorities |
| `app/Models/User.php` | Staff authenticatable + role + companies |
| `app/Models/Customer.php` | Customer authenticatable (guard wiring → Impl 3) |
| `app/Models/Company.php` | Company |
| `app/Models/Ticket.php` | Ticket + scopes (`open`, `closed`, `visibleTo`) |
| `app/Models/Message.php` | Thread message |
| `app/Models/Attachment.php` | File metadata |
| `app/Models/TicketEvent.php` | Event row model (no writers) |
| `app/Actions/Tickets/TransitionTicketStatus.php` | Status allow-list Action |
| `app/Exceptions/InvalidTicketStatusTransition.php` | Domain exception |
| `app/Providers/AppServiceProvider.php` | `preventLazyLoading` in local/testing |
| `database/migrations/*` | Schema for all domain tables + `users.role` |
| `database/factories/*` | Factories + states |
| `database/seeders/DatabaseSeeder.php` | Demo data |
| `tests/Feature/Domain/*.php` | Domain Feature tests |
| `tests/Pest.php` | `RefreshDatabase` for Feature |
| `docs/plans/helpdesk.md` | Sync B.2 / B.3 with this design |

---

### Task 1: Pest Feature uses RefreshDatabase

**Files:**
- Modify: `tests/Pest.php`
- Modify: `tests/Feature/ExampleTest.php` (only if it breaks)

**Interfaces:**
- Consumes: existing Pest + `Tests\TestCase`
- Produces: all Feature tests get `RefreshDatabase`

- [ ] **Step 1: Enable RefreshDatabase for Feature**

In `tests/Pest.php`, change the Feature extension to:

```php
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
```

Keep the `use Illuminate\Foundation\Testing\RefreshDatabase;` import.

- [ ] **Step 2: Run existing Feature tests**

**Running:** `make test` — confirm Example Feature still passes with RefreshDatabase.

Expected: PASS (or fix ExampleTest if it assumed no DB).

- [ ] **Step 3: User may commit**

User decides whether/when to commit. Agent does not run git.

---

### Task 2: Slice 2a — `Role` enum + `users.role`

**Files:**
- Create: `app/Enums/Role.php`
- Create: `database/migrations/xxxx_xx_xx_xxxxxx_add_role_to_users_table.php`
- Modify: `app/Models/User.php`
- Modify: `database/factories/UserFactory.php`
- Create: `tests/Feature/Domain/StaffUserTest.php`

**Interfaces:**
- Consumes: existing `users` table
- Produces: `App\Enums\Role` cases `Agent`, `Admin` (string values `agent`, `admin`); `User::$casts['role']`; factory states `agent()` / `admin()`

- [ ] **Step 1: Write the failing test**

Create `tests/Feature/Domain/StaffUserTest.php`:

```php
<?php

use App\Enums\Role;
use App\Models\User;

it('casts staff role enum', function () {
    $user = User::factory()->agent()->create();

    expect($user->role)->toBe(Role::Agent);
});

it('can create an admin user', function () {
    $user = User::factory()->admin()->create();

    expect($user->role)->toBe(Role::Admin);
});
```

- [ ] **Step 2: Run test to verify it fails**

**Running:** `make artisan cmd="test --filter=StaffUserTest"` (or `make test` filtered equivalently).

Expected: FAIL (missing enum / factory states / column).

- [ ] **Step 3: Add enum**

```php
<?php

namespace App\Enums;

enum Role: string
{
    case Agent = 'agent';
    case Admin = 'admin';
}
```

- [ ] **Step 4: Migration add `role` to users**

```php
Schema::table('users', function (Blueprint $table) {
    $table->string('role')->default('agent')->after('password');
});
```

Down: drop column `role`.

**Running:** `make artisan cmd="migrate"`

- [ ] **Step 5: Update User model**

- Add `role` to `#[Fillable]` (or fillable list).
- In `casts()`: `'role' => Role::class`.
- Add `companies(): BelongsToMany` stub only if Company already exists; otherwise add in Task 3.

- [ ] **Step 6: Update UserFactory**

```php
'role' => Role::Agent,

// states:
public function agent(): static
{
    return $this->state(fn () => ['role' => Role::Agent]);
}

public function admin(): static
{
    return $this->state(fn () => ['role' => Role::Admin]);
}
```

- [ ] **Step 7: Run tests — expect PASS**

**Running:** `make artisan cmd="test --filter=StaffUserTest"`

- [ ] **Step 8: User may commit**

---

### Task 3: Slice 2a — Company + `company_user`

**Files:**
- Create: `app/Models/Company.php`
- Create: `database/factories/CompanyFactory.php`
- Create: `database/migrations/xxxx_create_companies_table.php`
- Create: `database/migrations/xxxx_create_company_user_table.php`
- Modify: `app/Models/User.php` — `companies()` relation
- Create: `tests/Feature/Domain/CompanyTest.php`

**Interfaces:**
- Consumes: `User`
- Produces: `Company::users(): BelongsToMany`; `User::companies(): BelongsToMany`; pivot table `company_user` with unique (`company_id`, `user_id`)

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Models\Company;
use App\Models\User;

it('attaches staff users to a company', function () {
    $company = Company::factory()->create(['name' => 'Acme Support']);
    $agent = User::factory()->agent()->create();

    $company->users()->attach($agent);

    expect($company->users)->toHaveCount(1)
        ->and($agent->fresh()->companies->first()->is($company))->toBeTrue();
});
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Migrations**

`companies`: `id`, `name`, timestamps.

`company_user`: `id`, `foreignId('company_id')->constrained()->cascadeOnDelete()`, `foreignId('user_id')->constrained()->cascadeOnDelete()`, timestamps optional; **unique** `['company_id', 'user_id']`.

- [ ] **Step 4: Company model + factory**

```php
// Company
#[Fillable(['name'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
```

Factory: `'name' => fake()->company()`.

- [ ] **Step 5: User::companies()**

```php
public function companies(): BelongsToMany
{
    return $this->belongsToMany(Company::class);
}
```

- [ ] **Step 6: Migrate + run tests — PASS**

**Running:** `make artisan cmd="migrate"` then `make artisan cmd="test --filter=CompanyTest"`

- [ ] **Step 7: User may commit**

---

### Task 4: Slice 2a — Customer model

**Files:**
- Create: `app/Models/Customer.php`
- Create: `database/factories/CustomerFactory.php`
- Create: `database/migrations/xxxx_create_customers_table.php`
- Modify: `app/Models/Company.php` — optional `customers()` HasMany
- Create: `tests/Feature/Domain/CustomerTest.php`

**Interfaces:**
- Consumes: `Company` (optional FK)
- Produces: `Customer` extends `Authenticatable`; `company_id` nullable; **no** auth guard registration yet (Impl 3)

- [ ] **Step 1: Write the failing test**

```php
<?php

use App\Models\Company;
use App\Models\Customer;

it('can belong to a company optionally', function () {
    $company = Company::factory()->create();
    $withCompany = Customer::factory()->create(['company_id' => $company->id]);
    $guestAccount = Customer::factory()->create(['company_id' => null]);

    expect($withCompany->company->is($company))->toBeTrue()
        ->and($guestAccount->company)->toBeNull();
});
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Migration `customers`**

`id`, `company_id` nullable constrained nullOnDelete, `name`, `email` unique, `email_verified_at` nullable, `password`, `remember_token`, timestamps.

- [ ] **Step 4: Customer model**

Mirror `User` structure: `Authenticatable`, `HasFactory`, `Notifiable`, `#[Fillable]`, `#[Hidden]`, password hashed cast, `company(): BelongsTo`.

Do **not** edit `config/auth.php` in this task.

- [ ] **Step 5: Factory + tests PASS**

- [ ] **Step 6: User may commit**

---

### Task 5: Slice 2b — Ticket enums, model, scopes, preventLazyLoading

**Files:**
- Create: `app/Enums/TicketStatus.php`
- Create: `app/Enums/TicketPriority.php`
- Create: `app/Models/Ticket.php`
- Create: `database/factories/TicketFactory.php`
- Create: `database/migrations/xxxx_create_tickets_table.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Create: `tests/Feature/Domain/TicketTest.php`
- Create: `tests/Feature/Domain/TicketVisibilityTest.php`

**Interfaces:**
- Consumes: `Company`, `Customer`, `User`, `Role`
- Produces:
  - `TicketStatus`: `open`, `in_progress`, `waiting_customer`, `resolved`, `closed`
  - `TicketPriority`: `low`, `medium`, `high`
  - `Ticket::scopeOpen`, `scopeClosed`, `scopeVisibleTo(Builder, User $staff): void`
  - `Model::preventLazyLoading()` when `app()->environment(['local', 'testing'])`

- [ ] **Step 1: Write failing tests**

`TicketTest.php`:

```php
<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Ticket;

it('casts status and priority', function () {
    $ticket = Ticket::factory()->create([
        'status' => TicketStatus::Open,
        'priority' => TicketPriority::High,
    ]);

    expect($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->priority)->toBe(TicketPriority::High)
        ->and($ticket->tracking_token)->not->toBeEmpty();
});

it('filters open and closed scopes', function () {
    Ticket::factory()->create(['status' => TicketStatus::Open]);
    Ticket::factory()->create(['status' => TicketStatus::InProgress]);
    Ticket::factory()->create(['status' => TicketStatus::Closed]);
    Ticket::factory()->create(['status' => TicketStatus::Resolved]);

    expect(Ticket::query()->open()->count())->toBe(2)
        ->and(Ticket::query()->closed()->count())->toBe(2);
});
```

Define **open** = `open|in_progress|waiting_customer`; **closed** = `resolved|closed`.

`TicketVisibilityTest.php`:

```php
<?php

use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;

it('lets admin see all tickets', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->create();
    Ticket::factory()->create(['company_id' => $company->id]);
    Ticket::factory()->create(['company_id' => null]);

    expect(Ticket::query()->visibleTo($admin)->count())->toBe(2);
});

it('lets agent see own company tickets and company-less tickets', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $agent->companies()->attach($companyA);

    Ticket::factory()->create(['company_id' => $companyA->id]);
    Ticket::factory()->create(['company_id' => $companyB->id]);
    Ticket::factory()->create(['company_id' => null]);

    expect(Ticket::query()->visibleTo($agent)->count())->toBe(2);
});
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Enums**

```php
enum TicketStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case WaitingCustomer = 'waiting_customer';
    case Resolved = 'resolved';
    case Closed = 'closed';
}

enum TicketPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
}
```

- [ ] **Step 4: Migration `tickets`**

Columns:

- `foreignId('company_id')->nullable()->constrained()->nullOnDelete()`
- `foreignId('customer_id')->nullable()->constrained()->nullOnDelete()`
- `foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete()`
- `string('subject')`
- `string('status')`
- `string('priority')`
- `string('requester_name')`
- `string('requester_email')`
- `string('tracking_token')->unique()`
- timestamps

- [ ] **Step 5: Ticket model**

Relations: `company()`, `customer()`, `assignee()` (BelongsTo User), later `messages()`, `attachments()`, `events()`.

Scopes:

```php
public function scopeOpen(Builder $query): void
{
    $query->whereIn('status', [
        TicketStatus::Open,
        TicketStatus::InProgress,
        TicketStatus::WaitingCustomer,
    ]);
}

public function scopeClosed(Builder $query): void
{
    $query->whereIn('status', [
        TicketStatus::Resolved,
        TicketStatus::Closed,
    ]);
}

public function scopeVisibleTo(Builder $query, User $staff): void
{
    if ($staff->role === Role::Admin) {
        return;
    }

    $companyIds = $staff->companies()->pluck('companies.id');

    $query->where(function (Builder $q) use ($companyIds) {
        $q->whereNull('company_id')
            ->orWhereIn('company_id', $companyIds);
    });
}
```

- [ ] **Step 6: TicketFactory**

Defaults: status Open, priority Medium, fake subject/name/email, `tracking_token` => `Str::uuid()->toString()`, optional `forCompany` / `companyLess` states.

- [ ] **Step 7: preventLazyLoading**

In `AppServiceProvider::boot()`:

```php
Model::preventLazyLoading(! $this->app->isProduction());
```

(Spec: local + testing — `! isProduction()` covers both; do not enable in production.)

- [ ] **Step 8: Migrate + tests PASS**

- [ ] **Step 9: User may commit**

---

### Task 6: Slice 2c — Messages

**Files:**
- Create: `app/Models/Message.php`
- Create: `database/factories/MessageFactory.php`
- Create: `database/migrations/xxxx_create_messages_table.php`
- Modify: `app/Models/Ticket.php` — `messages()` HasMany
- Create: `tests/Feature/Domain/MessageTest.php`

**Interfaces:**
- Consumes: `Ticket`, `Customer`, `User`
- Produces: `Message` with `ticket_id`, nullable `customer_id`, nullable `user_id`, `body`, `is_internal` bool default false

- [ ] **Step 1: Failing test**

```php
<?php

use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;

it('belongs to a ticket and optional customer or staff author', function () {
    $ticket = Ticket::factory()->create();
    $customer = Customer::factory()->create();
    $agent = User::factory()->agent()->create();

    $fromCustomer = Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => $customer->id,
        'user_id' => null,
        'body' => 'Help please',
    ]);

    $fromAgent = Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => $agent->id,
        'body' => 'Looking into it',
        'is_internal' => true,
    ]);

    expect($ticket->messages)->toHaveCount(2)
        ->and($fromCustomer->customer->is($customer))->toBeTrue()
        ->and($fromAgent->user->is($agent))->toBeTrue()
        ->and($fromAgent->is_internal)->toBeTrue();
});
```

- [ ] **Step 2: Migration + model + factory + PASS**

Migration columns as above; FKs nullOnDelete where nullable authors.

- [ ] **Step 3: User may commit**

---

### Task 7: Slice 2d — Attachments

**Files:**
- Create: `app/Models/Attachment.php`
- Create: `database/factories/AttachmentFactory.php`
- Create: `database/migrations/xxxx_create_attachments_table.php`
- Modify: `app/Models/Ticket.php` — `attachments()`; optionally `Message::attachments()`
- Create: `tests/Feature/Domain/AttachmentTest.php`

**Interfaces:**
- Consumes: `Ticket`, `Message`
- Produces: Attachment metadata only (`disk`, `path`, `original_name`, `mime`, `size`); no Storage fake upload required

- [ ] **Step 1: Failing test**

```php
<?php

use App\Models\Attachment;
use App\Models\Ticket;

it('belongs to a ticket', function () {
    $ticket = Ticket::factory()->create();
    $attachment = Attachment::factory()->create([
        'ticket_id' => $ticket->id,
        'disk' => 'local',
        'path' => 'tickets/1/file.pdf',
        'original_name' => 'file.pdf',
        'mime' => 'application/pdf',
        'size' => 1024,
    ]);

    expect($ticket->attachments->first()->is($attachment))->toBeTrue();
});
```

- [ ] **Step 2: Migration**

`ticket_id` constrained cascadeOnDelete; `message_id` nullable constrained nullOnDelete; string columns for disk/path/original_name/mime; unsignedBigInteger `size`.

- [ ] **Step 3: Model, factory, PASS, user may commit**

---

### Task 8: Slice 2e — `ticket_events` schema

**Files:**
- Create: `app/Models/TicketEvent.php`
- Create: `database/migrations/xxxx_create_ticket_events_table.php`
- Modify: `app/Models/Ticket.php` — `events()` HasMany
- Create: `tests/Feature/Domain/TicketEventTest.php`

**Interfaces:**
- Consumes: `Ticket`, `User`
- Produces: table + model only; **no** Action writes events

- [ ] **Step 1: Failing test — can persist a row manually**

```php
<?php

use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

it('stores ticket event rows', function () {
    $ticket = Ticket::factory()->create();
    $actor = User::factory()->agent()->create();

    $event = TicketEvent::query()->create([
        'ticket_id' => $ticket->id,
        'user_id' => $actor->id,
        'type' => 'status_changed',
        'payload' => ['from' => 'open', 'to' => 'in_progress'],
    ]);

    expect($ticket->events)->toHaveCount(1)
        ->and($event->payload['to'])->toBe('in_progress');
});
```

- [ ] **Step 2: Migration + model (`payload` cast array) + PASS**

- [ ] **Step 3: User may commit**

---

### Task 9: Slice 2e — Status Transition Action

**Files:**
- Create: `app/Exceptions/InvalidTicketStatusTransition.php`
- Create: `app/Actions/Tickets/TransitionTicketStatus.php`
- Create: `tests/Feature/Domain/TransitionTicketStatusTest.php`

**Interfaces:**
- Consumes: `Ticket`, `TicketStatus`
- Produces:
  - `TransitionTicketStatus::execute(Ticket $ticket, TicketStatus $to): Ticket`
  - throws `InvalidTicketStatusTransition` when not allowed
  - uses `DB::transaction`
  - does **not** create `TicketEvent` rows

Allow-list:

| From | To |
|------|-----|
| open | in_progress, closed |
| in_progress | waiting_customer, resolved, closed |
| waiting_customer | in_progress, resolved, closed |
| resolved | closed, in_progress |
| closed | open |

- [ ] **Step 1: Write failing tests**

```php
<?php

use App\Actions\Tickets\TransitionTicketStatus;
use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketStatusTransition;
use App\Models\Ticket;
use App\Models\TicketEvent;

it('allows open to in_progress', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

    $updated = app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::InProgress);

    expect($updated->status)->toBe(TicketStatus::InProgress);
});

it('allows reopen closed to open', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Closed]);

    $updated = app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::Open);

    expect($updated->status)->toBe(TicketStatus::Open);
});

it('rejects illegal transitions', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

    app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::Resolved);
})->throws(InvalidTicketStatusTransition::class);

it('does not write ticket events yet', function () {
    $ticket = Ticket::factory()->create(['status' => TicketStatus::Open]);

    app(TransitionTicketStatus::class)->execute($ticket, TicketStatus::InProgress);

    expect(TicketEvent::query()->count())->toBe(0);
});
```

- [ ] **Step 2: Run — expect FAIL**

- [ ] **Step 3: Exception class**

```php
<?php

namespace App\Exceptions;

use App\Enums\TicketStatus;
use RuntimeException;

class InvalidTicketStatusTransition extends RuntimeException
{
    public static function from(TicketStatus $from, TicketStatus $to): self
    {
        return new self("Cannot transition ticket status from {$from->value} to {$to->value}.");
    }
}
```

- [ ] **Step 4: Action implementation**

```php
<?php

namespace App\Actions\Tickets;

use App\Enums\TicketStatus;
use App\Exceptions\InvalidTicketStatusTransition;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;

class TransitionTicketStatus
{
    /** @var array<string, list<string>> */
    private const ALLOWED = [
        TicketStatus::Open->value => ['in_progress', 'closed'],
        TicketStatus::InProgress->value => ['waiting_customer', 'resolved', 'closed'],
        TicketStatus::WaitingCustomer->value => ['in_progress', 'resolved', 'closed'],
        TicketStatus::Resolved->value => ['closed', 'in_progress'],
        TicketStatus::Closed->value => ['open'],
    ];

    public function execute(Ticket $ticket, TicketStatus $to): Ticket
    {
        return DB::transaction(function () use ($ticket, $to) {
            $from = $ticket->status;
            $allowed = self::ALLOWED[$from->value] ?? [];

            if (! in_array($to->value, $allowed, true)) {
                throw InvalidTicketStatusTransition::from($from, $to);
            }

            $ticket->update(['status' => $to]);

            return $ticket->refresh();
        });
    }
}
```

Note: if PHP disallows enum in const keys in this version, build the map in a private method returning `array<string, list<string>>` instead.

- [ ] **Step 5: Tests PASS**

- [ ] **Step 6: User may commit**

---

### Task 10: Demo seeder

**Files:**
- Modify: `database/seeders/DatabaseSeeder.php`

**Interfaces:**
- Consumes: all factories
- Produces: one company, admin, agent attached to company, customer (with and/or without company), sample tickets (company + company-less), a couple of messages

- [ ] **Step 1: Replace default seeder**

Seed deterministic emails for README later, e.g.:

- `admin@example.com` / Role Admin
- `agent@example.com` / Role Agent + attach company
- `customer@example.com` Customer
- passwords: `password` (hashed via factory)

Create ≥1 ticket with `company_id` set and ≥1 with `company_id` null; add messages from customer and agent.

- [ ] **Step 2: Run seeder**

**Running:** ask user before destructive refresh. Preferred:

```bash
make artisan cmd="migrate:fresh --seed"
```

only after user OK. Otherwise `db:seed` on empty domain tables.

- [ ] **Step 3: Full test suite green**

**Running:** `make test`

Expected: all PASS.

- [ ] **Step 4: User may commit**

---

### Task 11: Sync canonical plan + mark spec approved

**Files:**
- Modify: `docs/plans/helpdesk.md` — § B.2 Domain model and § B.3 Auth notes
- Modify: `docs/superpowers/specs/2026-12-18-impl-2-domain-model-design.md` — Status: approved

**Interfaces:**
- Consumes: this plan + approved design decisions
- Produces: helpdesk.md reflects customers≠users, nullable company on tickets, visibility rules, slices 2a–2e, Status Action in Impl 2

- [ ] **Step 1: Update `helpdesk.md` § B.2**

Replace bullets with something equivalent to:

```markdown
### 2. Domain model
- Separate identities: `customers` (portal) vs staff `users` (`agent`|`admin`)
- `companies`, `company_user`; tickets with nullable `company_id` (company-less visible to all agents)
- `tickets`, `messages`, `attachments`, `ticket_events` (schema; writers in Impl 7)
- Enums: status, priority, staff role; Status Transition Action + reopen (`closed→open`)
- Query scopes + eager load; `preventLazyLoading` in local/testing
- Factories + demo seeder
- Slices: 2a–2e (see Impl 2 plan)
```

Adjust § B.3 to note dual guards / Policies next; roles already on staff users.

- [ ] **Step 2: Set design spec status to `approved`**

- [ ] **Step 3: User may commit**

---

## Self-review (plan vs spec)

| Spec requirement | Task |
|------------------|------|
| Separate customers vs users | 4, 2–3 |
| companies + company_user | 3 |
| Role agent\|admin only | 2 |
| Ticket guest/tracking columns | 5 |
| Nullable company_id + visibleTo | 5 |
| open/closed scopes | 5 |
| preventLazyLoading | 5 |
| messages dual author FKs | 6 |
| attachments metadata | 7 |
| ticket_events schema only | 8 |
| Transition Action + reopen + no events | 9 |
| Demo seeder | 10 |
| Update helpdesk.md | 11 |
| No Policies / guards / UI / mail | Global Constraints |

No TBD placeholders. Commit steps are user-owned throughout.
