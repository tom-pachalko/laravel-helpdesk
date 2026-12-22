# Impl 5 — Customer Portal Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver the authenticated customer portal (`/portal`) on Livewire 4 — filtered own-ticket list, new ticket creation inheriting `customer->company_id`, public thread view & replies with Version B status transitions, safe guest-ticket claiming via matching verified email + `tracking_token`, and retiring public guest tracking once `customer_id !== null` — across slices 5a–5d.

**Architecture:** Encapsulate writes in three transactional Actions (`CreateCustomerTicket`, `AddCustomerReply` delegating transitions to `TransitionTicketStatus`, and `ClaimGuestTicket` rotating `tracking_token`), keep portal pages on a shared `@extends('layouts.customer-portal')` layout protected by `['auth:customer', 'verified']` and `TicketPolicy`, and mount four class-based Livewire 4 components (`CustomerTicketsList`, `TicketThread`, `CreateTicketForm`, `ClaimTicketForm`) that re-authorize via `Gate` on every mutation. Update `GuestTicketTrackingController` and `TrackTicketLookupForm` so tickets with `customer_id !== null` never expose content on public guest tracking URLs.

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.4`), Blade + Tailwind CSS v4, Pest 5, Laravel Pint, Larastan (level 5), PHPMD (`make qa`, `make test`).

**Spec:** [`docs/superpowers/specs/2026-12-22-impl-5-customer-portal-design.md`](../specs/2026-12-22-impl-5-customer-portal-design.md)

## Global Constraints

- Framework & runtime: Laravel 13 (`laravel/framework: ^13.17`) + `livewire/livewire: ^4.4` on PHP 8.5-fpm via Makefile wrappers (`make test`, `make qa`, `make artisan cmd="..."`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Pause after each slice/task, summarize changes and verification output, and wait for explicit user OK before starting the next slice.
- No customer-facing UI or endpoint to view/edit `company_id` or trigger company-ticket synchronization (deferred to Admin in Impl 6).
- All portal routes and Livewire components require an authenticated, verified `Customer` (`auth:customer` + `verified` + `TicketPolicy` authorization on initial load and Livewire mutations).
- Internal staff messages (`messages.is_internal = true`) must be excluded at the SQL query level (`where('is_internal', false)`) and eager-load `['user', 'customer']` so `Model::preventLazyLoading()` never throws.
- Use PHP class-based Livewire components in `app/Livewire/Portal/` with `camelCase` public properties (`$statusFilter`, `$trackingToken`, `$subject`, `$body`) + native `rules()` and pre-validation `trim()`, keeping `make qa` (`pint --test`, `phpstan` level 5, `phpmd`) green without silencing rules.
- Guard `@vite(['resources/css/app.css', 'resources/js/app.js'])` with `file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))` in `resources/views/layouts/customer-portal.blade.php` and display the signed-in customer's email in the header so `CustomerAuthenticationTest` continues passing in CI.
- Repo surface (code, routes, UI copy, comments, docs) is English.

## Review Focus

1. **Cross-customer access & internal-note isolation:** Customer A must receive `403 Forbidden` when visiting `GET /portal/tickets/{customerBTicket}` or mounting/submitting `TicketThread` for Customer B's ticket or an unclaimed guest ticket, and `is_internal = true` staff notes must never appear in rendered portal HTML (pinned in Task 2).
2. **Version B status transitions & activity sorting on customer reply:** Replying moves `waiting_customer` → `in_progress`, `resolved` → `in_progress`, and `closed` → `open`, while leaving `open` and `in_progress` unchanged and bumping `tickets.updated_at` so replied tickets sort first on `/portal` (pinned in Task 1 & Task 2).
3. **Anti-spoofing & lockout-safe guest ticket claiming:** Claiming returns `null` / one identical generic error when the token is unknown, already has `customer_id !== null`, or has a different `requester_email`; failed claim attempts consume a per-customer 5/60s `RateLimiter` without a self-claim reset bypass, and valid claims inherit `$customer->company_id` and rotate `tracking_token` (pinned in Task 1 & Task 4).
4. **Retiring public guest tracking when `customer_id !== null`:** `/tickets/track` lookup must treat customer-owned tickets as not found, and a valid signed `/tickets/track/{trackingToken}` URL for a ticket with `customer_id !== null` must redirect the signed-in owner to `route('portal.tickets.show', $ticket)` and show everyone else only a generic login notice with zero subject/status/message leakage (pinned in Task 4).
5. **Pre-validation whitespace trimming & CI Vite-less portal rendering:** Pasted whitespace in Livewire inputs (`subject`, `body`, `trackingToken`) is trimmed before `validate()`, and `/portal`, `/portal/tickets/create`, and `/portal/tickets/{ticket}` render HTTP `200` without `public/build/manifest.json` while preserving `$customer->email` on `GET /portal` (pinned in Task 2, Task 3 & Task 4).

## File Map

| Path | Responsibility |
|------|----------------|
| `app/Actions/Tickets/CreateCustomerTicket.php` | Transactional creation of customer-owned `Ticket` (inheriting `$customer->company_id`) + initial `Message` |
| `app/Actions/Tickets/AddCustomerReply.php` | Transactional customer `Message` creation + Version B status transition via `TransitionTicketStatus` / `touch()` |
| `app/Actions/Tickets/ClaimGuestTicket.php` | Transactional verified-email + `tracking_token` claim (`lockForUpdate`, inherits `company_id`, rotates `tracking_token`) |
| `app/Http/Controllers/CustomerPortalController.php` | `index` (`/portal`), `create` (`/portal/tickets/create`), and `show` (`/portal/tickets/{ticket}`) with `TicketPolicy` checks |
| `app/Http/Controllers/CustomerTicketClaimController.php` | `store` (`POST /portal/tickets/claim`) for one-click claim from `/tickets/track/{trackingToken}` |
| `app/Http/Controllers/GuestTicketTrackingController.php` | Redirect owner / hide content on `customer_id !== null`; pass `$canClaim` for matching signed-in verified customer |
| `app/Livewire/Guest/TrackTicketLookupForm.php` | Add `whereNull('customer_id')` so owned tickets are excluded from guest lookup |
| `app/Livewire/Portal/CustomerTicketsList.php` | Paginated own-ticket list with `all` / `open` / `closed` status filters |
| `app/Livewire/Portal/TicketThread.php` | Public message thread (`#[Locked] public Ticket $ticket`) + throttled customer reply form |
| `app/Livewire/Portal/CreateTicketForm.php` | Throttled new customer ticket form redirecting to `portal.tickets.show` |
| `app/Livewire/Portal/ClaimTicketForm.php` | Throttled *claim by tracking code* form on `/portal` |
| `resources/views/layouts/customer-portal.blade.php` | Authenticated customer portal Tailwind v4 shell (CI-safe `@vite`, nav, customer email, logout, status flash) |
| `resources/views/portal/index.blade.php` | `/portal` page hosting `CustomerTicketsList` (and `ClaimTicketForm` in Slice 5d) |
| `resources/views/portal/show.blade.php` | `/portal/tickets/{ticket}` page hosting `TicketThread` |
| `resources/views/portal/create.blade.php` | `/portal/tickets/create` page hosting `CreateTicketForm` |
| `resources/views/portal/home.blade.php` | Delete superseded Impl 3 placeholder once `portal/index.blade.php` replaces `portal.home` in Task 2 |
| `resources/views/livewire/portal/customer-tickets-list.blade.php` | Filter tabs (`All` / `Open` / `Resolved & Closed`), ticket rows, empty state, pagination |
| `resources/views/livewire/portal/ticket-thread.blade.php` | Ticket header, chronological public messages, and customer reply form |
| `resources/views/livewire/portal/create-ticket-form.blade.php` | New customer ticket form markup |
| `resources/views/livewire/portal/claim-ticket-form.blade.php` | Claim guest ticket form markup |
| `resources/views/guest/track-show.blade.php` | Show one-click *"Claim ticket to my account & reply"* button when `$canClaim` is true |
| `resources/views/guest/track-claimed.blade.php` | Generic login prompt (zero ticket data) when `/tickets/track/{trackingToken}` hits `customer_id !== null` |
| `routes/customer_portal.php` | Portal routes under `['auth:customer', 'verified']` (`portal.home`, `portal.tickets.create`, `portal.tickets.show`, `portal.tickets.claim`) |
| `routes/customer_auth.php` | Remove placeholder `Route::view('portal', 'portal.home')` moved to `routes/customer_portal.php` |
| `routes/web.php` | Require `routes/customer_portal.php` |
| `tests/Feature/Portal/CustomerTicketActionsTest.php` | Slice 5a tests for `CreateCustomerTicket`, `AddCustomerReply`, and `ClaimGuestTicket` |
| `tests/Feature/Portal/CustomerPortalListAndThreadTest.php` | Slice 5b tests for `/portal` filters/sorting and `/portal/tickets/{ticket}` thread/reply/ACL |
| `tests/Feature/Portal/CreateCustomerTicketPortalTest.php` | Slice 5c tests for `/portal/tickets/create` form, `company_id` inheritance, validation, and rate limit |
| `tests/Feature/Portal/ClaimGuestTicketPortalTest.php` | Slice 5d tests for portal claim form, one-click track-page claim, and retired public tracking on owned tickets |
| `tests/Feature/Guest/GuestTicketTrackingViewTest.php` | Update Slice 4b test to align with retired public tracking on `customer_id !== null` |
| `docs/plans/helpdesk.md` | Sync § B.5 Impl 5 summary and § B.6 Admin customer-company sync note |

---

### Task 1: Slice 5a — Domain Actions (`CreateCustomerTicket`, `AddCustomerReply`, `ClaimGuestTicket`)

**Files:**
- Create: `app/Actions/Tickets/CreateCustomerTicket.php`
- Create: `app/Actions/Tickets/AddCustomerReply.php`
- Create: `app/Actions/Tickets/ClaimGuestTicket.php`
- Test: `tests/Feature/Portal/CustomerTicketActionsTest.php`

**Interfaces:**
- Consumes: `App\Models\Customer`, `App\Models\Ticket`, `App\Models\Message`, `App\Actions\Tickets\TransitionTicketStatus`, `App\Support\EmailAddress`
- Produces:
  - `CreateCustomerTicket::execute(Customer $customer, string $subject, string $body): Ticket`
  - `AddCustomerReply::execute(Customer $customer, Ticket $ticket, string $body): Message`
  - `ClaimGuestTicket::execute(Customer $customer, string $trackingToken): ?Ticket`

- [ ] **Step 1: Write the failing test in `tests/Feature/Portal/CustomerTicketActionsTest.php`**

```php
<?php

use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Support\Str;

it('creates a customer ticket inheriting company_id and initial customer-authored public message', function () {
    $company = Company::factory()->create();
    $customerWithCompany = Customer::factory()->create([
        'company_id' => $company->id,
        'name' => 'Alice Corp',
        'email' => 'ALICE@Corp.test',
    ]);
    $customerWithoutCompany = Customer::factory()->create(['company_id' => null]);

    $companyTicket = app(CreateCustomerTicket::class)->execute(
        customer: $customerWithCompany,
        subject: '  SSO certificate renewal  ',
        body: '  Please update our SAML metadata.  ',
    );
    $directTicket = app(CreateCustomerTicket::class)->execute(
        customer: $customerWithoutCompany,
        subject: 'General question',
        body: 'Hello support.',
    );

    expect($companyTicket->company_id)->toBe($company->id)
        ->and($companyTicket->customer_id)->toBe($customerWithCompany->id)
        ->and($companyTicket->assignee_id)->toBeNull()
        ->and($companyTicket->status)->toBe(TicketStatus::Open)
        ->and($companyTicket->priority)->toBe(TicketPriority::Medium)
        ->and($companyTicket->requester_name)->toBe('Alice Corp')
        ->and($companyTicket->requester_email)->toBe('alice@corp.test')
        ->and(Str::isUuid($companyTicket->tracking_token))->toBeTrue()
        ->and($directTicket->company_id)->toBeNull();

    $firstMessage = $companyTicket->messages()->sole();
    expect($firstMessage->customer_id)->toBe($customerWithCompany->id)
        ->and($firstMessage->user_id)->toBeNull()
        ->and($firstMessage->is_internal)->toBeFalse()
        ->and($firstMessage->body)->toBe('Please update our SAML metadata.');
});

it('applies Version B status transitions and bumps updated_at on customer reply', function (TicketStatus $initial, TicketStatus $expected) {
    $customer = Customer::factory()->create();
    $past = now()->subHour();
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'status' => $initial,
        'updated_at' => $past,
    ]);

    $message = app(AddCustomerReply::class)->execute($customer, $ticket, '  Follow-up details  ');

    $freshTicket = $ticket->fresh();

    expect($message->customer_id)->toBe($customer->id)
        ->and($message->user_id)->toBeNull()
        ->and($message->is_internal)->toBeFalse()
        ->and($message->body)->toBe('Follow-up details')
        ->and($freshTicket->status)->toBe($expected)
        ->and($freshTicket->updated_at->gt($past))->toBeTrue();
})->with([
    'open stays open' => [TicketStatus::Open, TicketStatus::Open],
    'in_progress stays in_progress' => [TicketStatus::InProgress, TicketStatus::InProgress],
    'waiting_customer moves to in_progress' => [TicketStatus::WaitingCustomer, TicketStatus::InProgress],
    'resolved moves to in_progress' => [TicketStatus::Resolved, TicketStatus::InProgress],
    'closed reopens to open' => [TicketStatus::Closed, TicketStatus::Open],
]);

it('claims an unclaimed guest ticket with matching verified email, inherits company_id, and rotates tracking_token', function () {
    $company = Company::factory()->create();
    $customer = Customer::factory()->create([
        'company_id' => $company->id,
        'email' => 'claimant@example.com',
    ]);
    $guestTicket = Ticket::factory()->create([
        'company_id' => null,
        'customer_id' => null,
        'requester_email' => 'CLAIMANT@Example.com',
    ]);
    $originalToken = $guestTicket->tracking_token;

    $claimed = app(ClaimGuestTicket::class)->execute($customer, "  {$originalToken}  ");

    expect($claimed)->not->toBeNull()
        ->and($claimed->id)->toBe($guestTicket->id)
        ->and($claimed->customer_id)->toBe($customer->id)
        ->and($claimed->company_id)->toBe($company->id)
        ->and($claimed->tracking_token)->not->toBe($originalToken)
        ->and(Str::isUuid($claimed->tracking_token))->toBeTrue();
});

it('refuses to claim when customer is unverified, email differs, token is unknown, or ticket is already owned', function () {
    $verified = Customer::factory()->create(['email' => 'owner@example.com']);
    $unverified = Customer::factory()->unverified()->create(['email' => 'owner2@example.com']);
    $otherCustomer = Customer::factory()->create(['email' => 'other@example.com']);

    $unverifiedMatchTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'owner2@example.com']);
    $otherEmailTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'someone-else@example.com']);
    $alreadyOwnedTicket = Ticket::factory()->create(['customer_id' => $otherCustomer->id, 'requester_email' => 'owner@example.com']);

    $action = app(ClaimGuestTicket::class);

    expect($action->execute($unverified, $unverifiedMatchTicket->tracking_token))->toBeNull()
        ->and($action->execute($verified, $otherEmailTicket->tracking_token))->toBeNull()
        ->and($action->execute($verified, $alreadyOwnedTicket->tracking_token))->toBeNull()
        ->and($action->execute($verified, '00000000-0000-0000-0000-000000000000'))->toBeNull()
        ->and($action->execute($verified, '   '))->toBeNull();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CustomerTicketActionsTest"`  
Expected: FAIL (`Target class [App\Actions\Tickets\CreateCustomerTicket] does not exist`).

- [ ] **Step 3: Implement `CreateCustomerTicket`, `AddCustomerReply`, and `ClaimGuestTicket`**

- In `app/Actions/Tickets/CreateCustomerTicket.php`: inside `DB::transaction`, create `Ticket` (`company_id: $customer->company_id`, `customer_id: $customer->id`, `assignee_id: null`, `subject: trim($subject)`, `status: TicketStatus::Open`, `priority: TicketPriority::Medium`, `requester_name: $customer->name`, `requester_email: EmailAddress::normalize($customer->email)`, `tracking_token: (string) Str::uuid()`) + initial public `Message` (`customer_id: $customer->id`, `user_id: null`, `body: trim($body)`, `is_internal: false`) and return `$ticket`.
- In `app/Actions/Tickets/AddCustomerReply.php`: inject `TransitionTicketStatus`, inside `DB::transaction` create the customer `Message` (`customer_id: $customer->id`, `user_id: null`, `body: trim($body)`, `is_internal: false`), map `WaitingCustomer | Resolved => InProgress`, `Closed => Open`, `Open | InProgress => null`; call `$this->transitionTicketStatus->execute($ticket, $target)` when non-null, else `$ticket->touch()`; return `$message`.
- In `app/Actions/Tickets/ClaimGuestTicket.php`: return `null` when `! $customer->hasVerifiedEmail()` or `trim($trackingToken) === ''`; inside `DB::transaction`, lock matching `where('tracking_token', trim($trackingToken))->whereNull('customer_id')->lockForUpdate()->first()`; verify normalized emails match; update `customer_id`, `company_id` (`$ticket->company_id ?? $customer->company_id`), and `tracking_token` (`(string) Str::uuid()`); return `$ticket->refresh()`.

- [ ] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 5a changes and verification output. Wait for user OK before Task 2.

---

### Task 2: Slice 5b — Portal shell, own-ticket list & filters (`GET /portal`), and ticket thread & reply (`GET /portal/tickets/{ticket}`)

**Files:**
- Create: `resources/views/layouts/customer-portal.blade.php`
- Create: `app/Http/Controllers/CustomerPortalController.php`
- Create: `app/Livewire/Portal/CustomerTicketsList.php`
- Create: `app/Livewire/Portal/TicketThread.php`
- Create: `resources/views/portal/index.blade.php`
- Create: `resources/views/portal/show.blade.php`
- Create: `resources/views/livewire/portal/customer-tickets-list.blade.php`
- Create: `resources/views/livewire/portal/ticket-thread.blade.php`
- Create: `routes/customer_portal.php`
- Modify: `routes/customer_auth.php`
- Modify: `routes/web.php`
- Modify: `resources/views/portal/home.blade.php` (remove or replace via `portal/index.blade.php` — delete unused `home.blade.php`)
- Test: `tests/Feature/Portal/CustomerPortalListAndThreadTest.php`

**Interfaces:**
- Consumes: `AddCustomerReply` (Task 1), `TicketPolicy`, `TicketStatus::label()`, `'customer'` guard
- Produces:
  - Layout `layouts.customer-portal` (displays `$customer->email`, `My Tickets` → `route('portal.home')`, `@if (Route::has('portal.tickets.create'))` `New Ticket`, `Log out`, flash `session('status')`, CI-safe `@vite`)
  - `GET /portal` (`portal.home`) and `GET /portal/tickets/{ticket}` (`portal.tickets.show`) under `['auth:customer', 'verified']`
  - `App\Livewire\Portal\CustomerTicketsList` (`$statusFilter = 'all'`, `setStatusFilter(string $filter): void`)
  - `App\Livewire\Portal\TicketThread` (`#[Locked] public Ticket $ticket`, `$body = ''`, `submitReply(AddCustomerReply $addCustomerReply): void`)

- [ ] **Step 1: Write the failing test in `tests/Feature/Portal/CustomerPortalListAndThreadTest.php`**

```php
<?php

use App\Enums\TicketStatus;
use App\Livewire\Portal\CustomerTicketsList;
use App\Livewire\Portal\TicketThread;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Livewire\Livewire;

it('lists only the signed-in customers tickets ordered by latest activity and filters by open and closed', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();

    $olderOpen = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Older open issue',
        'status' => TicketStatus::Open,
        'updated_at' => now()->subHours(2),
    ]);
    $newerWaiting = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Newer waiting issue',
        'status' => TicketStatus::WaitingCustomer,
        'updated_at' => now()->subMinutes(10),
    ]);
    $closedTicket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Closed archive issue',
        'status' => TicketStatus::Closed,
        'updated_at' => now()->subDay(),
    ]);
    Ticket::factory()->create([
        'customer_id' => $otherCustomer->id,
        'subject' => 'Other customers private ticket',
    ]);
    Ticket::factory()->create([
        'customer_id' => null,
        'subject' => 'Unclaimed guest ticket',
    ]);

    $this->actingAs($customer, 'customer')
        ->get('/portal')
        ->assertOk()
        ->assertSee($customer->email)
        ->assertSeeInOrder(['Newer waiting issue', 'Older open issue', 'Closed archive issue'])
        ->assertDontSee('Other customers private ticket')
        ->assertDontSee('Unclaimed guest ticket');

    Livewire::actingAs($customer, 'customer')
        ->test(CustomerTicketsList::class)
        ->call('setStatusFilter', 'open')
        ->assertSee($newerWaiting->subject)
        ->assertSee($olderOpen->subject)
        ->assertDontSee($closedTicket->subject)
        ->call('setStatusFilter', 'closed')
        ->assertSee($closedTicket->subject)
        ->assertDontSee($newerWaiting->subject);
});

it('forbids viewing or replying to another customers ticket or an unclaimed guest ticket', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $otherTicket = Ticket::factory()->create(['customer_id' => $otherCustomer->id]);
    $guestTicket = Ticket::factory()->create(['customer_id' => null]);

    $this->actingAs($customer, 'customer')
        ->get(route('portal.tickets.show', $otherTicket))
        ->assertForbidden();

    $this->actingAs($customer, 'customer')
        ->get(route('portal.tickets.show', $guestTicket))
        ->assertForbidden();

    Livewire::actingAs($customer, 'customer')
        ->test(TicketThread::class, ['ticket' => $otherTicket])
        ->assertForbidden();
});

it('renders public messages without internal notes, posts throttled replies, and transitions closed or waiting tickets', function () {
    $customer = Customer::factory()->create(['name' => 'Clara Client']);
    $agent = User::factory()->agent()->create(['name' => 'Sam Support']);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'Export CSV broken',
        'status' => TicketStatus::Closed,
    ]);

    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'user_id' => $agent->id,
        'body' => 'Internal staff diagnosis.',
        'is_internal' => true,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'user_id' => $agent->id,
        'body' => 'Closing as resolved; reply anytime to reopen.',
        'is_internal' => false,
    ]);

    $this->actingAs($customer, 'customer')
        ->get(route('portal.tickets.show', $ticket))
        ->assertOk()
        ->assertSee('Export CSV broken')
        ->assertSee('Sam Support')
        ->assertSee('Closing as resolved; reply anytime to reopen.')
        ->assertDontSee('Internal staff diagnosis.');

    Livewire::actingAs($customer, 'customer')
        ->test(TicketThread::class, ['ticket' => $ticket])
        ->set('body', '   ')
        ->call('submitReply')
        ->assertHasErrors(['body' => 'required'])
        ->set('body', '  Still failing on Safari 18.  ')
        ->call('submitReply')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSee('Still failing on Safari 18.')
        ->assertSee('Open');

    expect($ticket->fresh()->status)->toBe(TicketStatus::Open);

    foreach (range(1, 9) as $attempt) {
        Livewire::actingAs($customer, 'customer')
            ->test(TicketThread::class, ['ticket' => $ticket->fresh()])
            ->set('body', "Reply {$attempt}")
            ->call('submitReply')
            ->assertHasNoErrors();
    }

    Livewire::actingAs($customer, 'customer')
        ->test(TicketThread::class, ['ticket' => $ticket->fresh()])
        ->set('body', 'Reply 11 over limit')
        ->call('submitReply')
        ->assertHasErrors(['body'])
        ->assertSee('Too many replies.');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CustomerPortalListAndThreadTest"`  
Expected: FAIL (`CustomerTicketsList` / `portal.tickets.show` missing; `/portal` still renders Impl 3 placeholder).

- [ ] **Step 3: Implement portal layout, controller, `CustomerTicketsList`, `TicketThread`, views, and `routes/customer_portal.php`**

- Create `resources/views/layouts/customer-portal.blade.php` with CI-safe `@vite` guard, header links (`My Tickets` → `route('portal.home')`, `@if (Route::has('portal.tickets.create'))` `New Ticket` → `route('portal.tickets.create')`), signed-in customer name & email, `POST route('logout')` button, `session('status')` banner, and `@yield('content')`.
- Create `app/Http/Controllers/CustomerPortalController.php`:
  - `index(): View` → `view('portal.index')`
  - `show(Request $request, Ticket $ticket): View` → authorize `Gate::forUser($this->customer($request))->authorize('view', $ticket)` and render `view('portal.show', ['ticket' => $ticket])`.
- Create `app/Livewire/Portal/CustomerTicketsList.php` (`WithPagination`, `$statusFilter = 'all'`, `setStatusFilter(string $filter): void` clamping to `['all', 'open', 'closed']` and calling `$this->resetPage()`, querying `Ticket::query()->where('customer_id', $customer->id)` with `->open()` / `->closed()`, `orderByDesc('updated_at')->orderByDesc('id')->paginate(10)`) + `resources/views/livewire/portal/customer-tickets-list.blade.php`.
- Create `app/Livewire/Portal/TicketThread.php` (`#[Locked] public Ticket $ticket`, `public string $body = ''`, `mount()` and `render()` authorizing `view`, `submitReply(AddCustomerReply $addCustomerReply)` authorizing `reply` + 10/60s `'customer-ticket-reply:'.$customer->id` `RateLimiter` + trimming `$this->body` before `validate()` + calling `$addCustomerReply->execute(...)` + resetting `$this->body` + `$this->ticket->refresh()`, `render()` querying `where('is_internal', false)->with(['user', 'customer'])->orderBy('created_at')->orderBy('id')->get()`) + `resources/views/livewire/portal/ticket-thread.blade.php`.
- Create `resources/views/portal/index.blade.php` and `resources/views/portal/show.blade.php`; remove `Route::view('portal', 'portal.home')` from `routes/customer_auth.php`, wire `routes/customer_portal.php` (required from `routes/web.php`), and delete the old `resources/views/portal/home.blade.php` placeholder via PHP/unlink or omit dead reference.

- [ ] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests including `CustomerAuthenticationTest` green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 5b changes and verification output. Wait for user OK before Task 3.

---

### Task 3: Slice 5c — Create new ticket in customer portal (`GET /portal/tickets/create`)

**Files:**
- Modify: `app/Http/Controllers/CustomerPortalController.php`
- Create: `app/Livewire/Portal/CreateTicketForm.php`
- Create: `resources/views/portal/create.blade.php`
- Create: `resources/views/livewire/portal/create-ticket-form.blade.php`
- Modify: `routes/customer_portal.php`
- Test: `tests/Feature/Portal/CreateCustomerTicketPortalTest.php`

**Interfaces:**
- Consumes: `CreateCustomerTicket` (Task 1), `layouts.customer-portal` & route `portal.tickets.show` (Task 2), `TicketPolicy::create`
- Produces:
  - `GET /portal/tickets/create` (`portal.tickets.create`) under `['auth:customer', 'verified']`
  - `App\Livewire\Portal\CreateTicketForm` (`$subject = ''`, `$body = ''`, `submit(CreateCustomerTicket $createCustomerTicket): void`)

- [ ] **Step 1: Write the failing test in `tests/Feature/Portal/CreateCustomerTicketPortalTest.php`**

```php
<?php

use App\Livewire\Portal\CreateTicketForm;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use Livewire\Livewire;

it('renders the new ticket page for verified customers and redirects unverified customers', function () {
    $verified = Customer::factory()->create();
    $unverified = Customer::factory()->unverified()->create();

    $this->actingAs($unverified, 'customer')
        ->get('/portal/tickets/create')
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($verified, 'customer')
        ->get('/portal/tickets/create')
        ->assertOk()
        ->assertSee('Create a new ticket')
        ->assertSeeLivewire(CreateTicketForm::class);
});

it('creates a ticket inheriting customer company_id, redirects to thread view, and throttles after five creations', function () {
    $company = Company::factory()->create();
    $customer = Customer::factory()->create(['company_id' => $company->id]);

    Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', '   ')
        ->set('body', '')
        ->call('submit')
        ->assertHasErrors(['subject' => 'required', 'body' => 'required']);

    $component = Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', '  API webhook timeout  ')
        ->set('body', '  Requests time out after 30 seconds.  ')
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = Ticket::query()->sole();

    $component->assertRedirect(route('portal.tickets.show', $ticket));
    expect($ticket->customer_id)->toBe($customer->id)
        ->and($ticket->company_id)->toBe($company->id)
        ->and($ticket->subject)->toBe('API webhook timeout');

    foreach (range(2, 5) as $attempt) {
        Livewire::actingAs($customer, 'customer')
            ->test(CreateTicketForm::class)
            ->set('subject', "Issue {$attempt}")
            ->set('body', 'Details')
            ->call('submit')
            ->assertHasNoErrors();
    }

    Livewire::actingAs($customer, 'customer')
        ->test(CreateTicketForm::class)
        ->set('subject', 'Issue 6')
        ->set('body', 'Details')
        ->call('submit')
        ->assertHasErrors(['subject'])
        ->assertSee('Too many ticket submissions.');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CreateCustomerTicketPortalTest"`  
Expected: FAIL (`404` / route mismatch because `/portal/tickets/create` matches `{ticket}` or is undefined, and `CreateTicketForm` does not exist).

- [ ] **Step 3: Implement `CustomerPortalController::create`, `CreateTicketForm`, views, and route**

- In `routes/customer_portal.php`: register `Route::get('/portal/tickets/create', [CustomerPortalController::class, 'create'])->name('portal.tickets.create');` **above** `/portal/tickets/{ticket}`.
- In `app/Http/Controllers/CustomerPortalController.php`: add `create(Request $request): View` authorizing `Gate::forUser($this->customer($request))->authorize('create', Ticket::class)` and returning `view('portal.create')`.
- Create `app/Livewire/Portal/CreateTicketForm.php` (`$subject = ''`, `$body = ''`, `rules()`, `submit(CreateCustomerTicket $createCustomerTicket)` authorizing `create`, checking 5/60s `'customer-ticket-create:'.$customer->id` `RateLimiter` before `validate()`, trimming inputs before `validate()`, hitting `RateLimiter`, creating ticket, flashing `'status' => 'Your ticket has been created.'`, redirecting to `route('portal.tickets.show', $ticket)`).
- Create `resources/views/livewire/portal/create-ticket-form.blade.php` and `resources/views/portal/create.blade.php`.

- [ ] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 5c changes and verification output. Wait for user OK before Task 4.

---

### Task 4: Slice 5d — Claim guest tickets, retire public tracking on owned tickets, and sync canonical plan

**Files:**
- Create: `app/Livewire/Portal/ClaimTicketForm.php`
- Create: `resources/views/livewire/portal/claim-ticket-form.blade.php`
- Modify: `resources/views/portal/index.blade.php`
- Create: `app/Http/Controllers/CustomerTicketClaimController.php`
- Modify: `routes/customer_portal.php`
- Modify: `app/Http/Controllers/GuestTicketTrackingController.php`
- Modify: `app/Livewire/Guest/TrackTicketLookupForm.php`
- Modify: `resources/views/guest/track-show.blade.php`
- Create: `resources/views/guest/track-claimed.blade.php`
- Modify: `tests/Feature/Guest/GuestTicketTrackingViewTest.php`
- Create: `tests/Feature/Portal/ClaimGuestTicketPortalTest.php`
- Modify: `docs/plans/helpdesk.md`

**Interfaces:**
- Consumes: `ClaimGuestTicket` (Task 1), `portal.tickets.show` & `portal/index.blade.php` (Task 2), `GuestTicketTrackingController` & `TrackTicketLookupForm` (Impl 4)
- Produces:
  - `App\Livewire\Portal\ClaimTicketForm` (`$trackingToken = ''`, `claim(ClaimGuestTicket $claimGuestTicket): void`) embedded on `GET /portal`
  - `POST /portal/tickets/claim` (`portal.tickets.claim`, `['auth:customer', 'verified', 'throttle:6,1']`) via `CustomerTicketClaimController::store`
  - Public tracking retirement for `customer_id !== null` across `TrackTicketLookupForm` and `GuestTicketTrackingController`

- [ ] **Step 1: Write `tests/Feature/Portal/ClaimGuestTicketPortalTest.php` and update `tests/Feature/Guest/GuestTicketTrackingViewTest.php`**

In `tests/Feature/Guest/GuestTicketTrackingViewTest.php`, update the third test to set `'customer_id' => null` (so it tests guest tracking on an unclaimed guest ticket) and add assertions in `ClaimGuestTicketPortalTest.php` covering `customer_id !== null` retirement:

```php
<?php

use App\Livewire\Guest\TrackTicketLookupForm;
use App\Livewire\Portal\ClaimTicketForm;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('claims an unclaimed guest ticket from /portal, inherits company_id, rotates token, and retires public tracking', function () {
    $company = Company::factory()->create();
    $customer = Customer::factory()->create([
        'company_id' => $company->id,
        'email' => 'alice@example.com',
    ]);
    $ticket = Ticket::factory()->create([
        'company_id' => null,
        'customer_id' => null,
        'subject' => 'Guest VPN setup help',
        'requester_email' => 'ALICE@Example.com',
    ]);
    $oldToken = $ticket->tracking_token;
    $oldSignedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $oldToken]);

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', "  {$oldToken}  ")
        ->call('claim')
        ->assertHasNoErrors()
        ->assertRedirect(route('portal.tickets.show', $ticket));

    $claimed = $ticket->fresh();
    expect($claimed->customer_id)->toBe($customer->id)
        ->and($claimed->company_id)->toBe($company->id)
        ->and($claimed->tracking_token)->not->toBe($oldToken);

    $this->get($oldSignedUrl)->assertNotFound();

    $newSignedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $claimed->tracking_token]);

    auth('customer')->logout();

    $this->get($newSignedUrl)
        ->assertOk()
        ->assertSee('belongs to a customer account')
        ->assertDontSee('Guest VPN setup help');

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'alice@example.com')
        ->set('trackingToken', $claimed->tracking_token)
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No ticket found matching that email address and tracking code.');

    $this->actingAs($customer, 'customer')
        ->get($newSignedUrl)
        ->assertRedirect(route('portal.tickets.show', $claimed));
});

it('shows one-click claim on guest tracking page only to a signed-in verified customer with matching email', function () {
    $owner = Customer::factory()->create(['email' => 'match@example.com']);
    $stranger = Customer::factory()->create(['email' => 'stranger@example.com']);
    $ticket = Ticket::factory()->create([
        'customer_id' => null,
        'subject' => 'Pre-account billing issue',
        'requester_email' => 'match@example.com',
    ]);
    Message::factory()->create(['ticket_id' => $ticket->id, 'body' => 'Initial guest question.']);

    $signedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    $this->actingAs($stranger, 'customer')
        ->get($signedUrl)
        ->assertOk()
        ->assertDontSee('Claim ticket to my account');

    $this->actingAs($stranger, 'customer')
        ->post(route('portal.tickets.claim'), ['tracking_token' => $ticket->tracking_token])
        ->assertForbidden();

    $this->actingAs($owner, 'customer')
        ->get($signedUrl)
        ->assertOk()
        ->assertSee('Claim ticket to my account');

    $this->actingAs($owner, 'customer')
        ->post(route('portal.tickets.claim'), ['tracking_token' => $ticket->tracking_token])
        ->assertRedirect(route('portal.tickets.show', $ticket));

    expect($ticket->fresh()->customer_id)->toBe($owner->id);
});

it('returns a generic error for wrong-email or unknown tokens and throttles after five failed claims without reset bypass', function () {
    $customer = Customer::factory()->create(['email' => 'me@example.com']);
    $otherGuestTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'other@example.com']);
    $ownGuestTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'me@example.com']);

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', $otherGuestTicket->tracking_token)
        ->call('claim')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No unclaimed guest ticket matching your account email was found for that tracking code.');

    foreach (range(1, 3) as $attempt) {
        Livewire::actingAs($customer, 'customer')
            ->test(ClaimTicketForm::class)
            ->set('trackingToken', "00000000-0000-0000-0000-00000000000{$attempt}")
            ->call('claim')
            ->assertHasErrors(['trackingToken']);
    }

    // Valid claim must not clear failure counter
    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', $ownGuestTicket->tracking_token)
        ->call('claim')
        ->assertHasNoErrors();

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', '00000000-0000-0000-0000-000000000099')
        ->call('claim')
        ->assertHasErrors(['trackingToken']);

    Livewire::actingAs($customer, 'customer')
        ->test(ClaimTicketForm::class)
        ->set('trackingToken', '00000000-0000-0000-0000-000000000100')
        ->call('claim')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('Too many claim attempts.');
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `make artisan cmd="test --filter=ClaimGuestTicketPortalTest"`  
Expected: FAIL (`ClaimTicketForm` and `portal.tickets.claim` missing).

- [ ] **Step 3: Implement `ClaimTicketForm`, `CustomerTicketClaimController`, guest-tracking retirement, and `docs/plans/helpdesk.md` sync**

- Create `app/Livewire/Portal/ClaimTicketForm.php` + `resources/views/livewire/portal/claim-ticket-form.blade.php` and embed `<livewire:portal.claim-ticket-form />` on `resources/views/portal/index.blade.php`.
- Create `app/Http/Controllers/CustomerTicketClaimController.php` (`store(Request $request, ClaimGuestTicket $claimGuestTicket): RedirectResponse`) and register `POST /portal/tickets/claim` (`portal.tickets.claim`, `middleware('throttle:6,1')`) in `routes/customer_portal.php`.
- Update `app/Livewire/Guest/TrackTicketLookupForm.php` to add `->whereNull('customer_id')` to the `Ticket::query()` lookup.
- Update `app/Http/Controllers/GuestTicketTrackingController.php`, `resources/views/guest/track-show.blade.php`, and create `resources/views/guest/track-claimed.blade.php`:
  - When `$ticket->customer_id !== null`: redirect signed-in verified owner to `route('portal.tickets.show', $ticket)`, otherwise render `guest.track-claimed` (containing `'This ticket belongs to a customer account.'` and zero ticket subject/status/messages).
  - When `$ticket->customer_id === null`: pass `'canClaim' => ...` to `guest.track-show` and render the `POST route('portal.tickets.claim')` button when `true`.
- Update `docs/plans/helpdesk.md` § B.5 (Impl 5 deliverables + plan link) and § B.6 (Admin customer-to-company assignment syncing `company_id` across all customer tickets and clearing incompatible `assignee_id`).

- [ ] **Step 4: Run full test suite and QA gate**

Run: `make test && make qa`  
Expected: PASS (full Pest suite green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Final checkpoint — stop for user review and optional commit**

Summarize Slice 5d and overall Impl 5 completion (including final review findings and manual browser check notes). Wait for user OK.
