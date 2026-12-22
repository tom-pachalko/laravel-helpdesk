# Impl 4 — Guest Portal Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver the public guest helpdesk portal on Livewire 4 — transactional guest ticket submission with IP rate limiting, cryptographically signed read-only status/thread tracking, and an *email + tracking code* lookup form — split across slices 4a–4d.

**Architecture:** Install `livewire/livewire:^4.0` (matching Laravel 13 and future Filament v5), encapsulate ticket + initial public message persistence in `App\Actions\Tickets\CreateGuestTicket` (`DB::transaction`, always `customer_id = null` and `priority = Medium`), protect the read-only thread view (`GET /tickets/track/{trackingToken}`) behind Laravel's `'signed'` middleware before querying the database, and expose two class-based Livewire 4 components (`SubmitTicketForm` on `/` and `TrackTicketLookupForm` on `/tickets/track`) that validate via native `rules()`, enforce IP `RateLimiter` budgets, and redirect to `URL::signedRoute('tickets.track', ...)`.

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.0`), Blade + Tailwind CSS v4, Pest 5, Laravel Pint, Larastan (level 5), PHPMD (`make qa`, `make test`).

**Spec:** [`docs/superpowers/specs/2026-12-22-impl-4-guest-portal-design.md`](../specs/2026-12-22-impl-4-guest-portal-design.md)

## Global Constraints

- Framework & packages: Laravel 13 (`laravel/framework: ^13.17`) + `livewire/livewire: ^4.0` on PHP 8.5-fpm via Makefile wrappers (`make composer`, `make artisan`, `make test`, `make qa`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Pause after each slice/task, summarize changes and verification output, and wait for explicit user OK before starting the next slice.
- Guest ticket submissions **must always** persist `customer_id = null`, `company_id = null`, `assignee_id = null`, `status = TicketStatus::Open`, and `priority = TicketPriority::Medium` (never auto-linking to an existing `Customer` by email).
- Guest tracking is strictly **read-only** and must exclude `messages.is_internal = true` at the SQL query level while eager-loading `['user', 'customer']` so `Model::preventLazyLoading()` never throws.
- Use PHP class-based Livewire components in `app/Livewire/Guest/` with `camelCase` public properties (`$requesterName`, `$requesterEmail`, `$trackingToken`) + `validationAttributes()` so Larastan (level 5) and PHPMD (`CamelCasePropertyName` in `phpmd.xml`) pass without silencing rules.
- Guard `@vite(['resources/css/app.css', 'resources/js/app.js'])` with `file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))` in `resources/views/layouts/guest-portal.blade.php` for CI compatibility.
- Repo surface (code, routes, UI copy, comments, docs) is English.

## Review Focus

1. **Unauthenticated guest spoofing an existing verified customer's email (`ALICE@example.com`):** Submitting a guest ticket using a verified `Customer`'s email must keep `tickets.customer_id === null` rather than associating the ticket with that account (pinned in Task 1 & Task 3).
2. **Token-existence oracle & internal-note leakage on `/tickets/track/{trackingToken}`:** Unsigned or tampered requests to `/tickets/track/nonexistent-token` must return `403 Forbidden` (never `404 Not Found`) without querying `tickets`, and valid signed requests must never render `is_internal = true` staff notes or trigger `LazyLoadingViolationException` (pinned in Task 2).
3. **Validation typos vs. spam rate limiting on `SubmitTicketForm`:** Failed field validation must not consume the 5-tickets/60s IP quota, whereas 5 valid ticket creations lock out the 6th submission until 61 seconds elapse (pinned in Task 3).
4. **Enumeration-free, case-insensitive lookup on `TrackTicketLookupForm`:** Wrong email + real token and real email + wrong token must return the exact same generic error message on `trackingToken` and share the 5-failures/60s IP lockout, while mixed-case input matches mixed-case stored `requester_email` on both SQLite and MySQL (pinned in Task 4).
5. **Existing `/` navigation & CI Vite-less rendering:** Replacing `GET /` with the guest portal landing page must render HTTP `200` without `public/build/manifest.json` and preserve the `Customer Portal` nav link asserted by `CustomerAuthenticationTest` when a `Customer` is signed in (pinned in Task 2 & Task 3).

## File Map

| Path | Responsibility |
|------|----------------|
| `composer.json` / `composer.lock` | Add `livewire/livewire: ^4.0` |
| `app/Enums/TicketStatus.php` | Add `label(): string` human-readable status labels for badges |
| `app/Actions/Tickets/CreateGuestTicket.php` | Transactional creation of guest `Ticket` + initial public `Message` |
| `app/Http/Controllers/GuestTicketTrackingController.php` | Read-only signed tracking view controller (`show(string $trackingToken): View`) |
| `app/Livewire/Guest/SubmitTicketForm.php` | Livewire 4 guest ticket submission form (`rules()`, IP `RateLimiter`, signed redirect) |
| `app/Livewire/Guest/TrackTicketLookupForm.php` | Livewire 4 *email + tracking code* lookup form (`rules()`, IP `RateLimiter`, signed redirect) |
| `resources/views/layouts/guest-portal.blade.php` | Public helpdesk Tailwind v4 layout with CI-safe `@vite` guard and customer auth nav |
| `resources/views/guest/track-show.blade.php` | Read-only ticket status, confirmation callout, public thread, and login/register CTA |
| `resources/views/guest/home.blade.php` | Public landing page (`GET /`) hosting `<livewire:guest.submit-ticket-form />` |
| `resources/views/guest/track-lookup.blade.php` | Lookup page (`GET /tickets/track`) hosting `<livewire:guest.track-ticket-lookup-form />` |
| `resources/views/livewire/guest/submit-ticket-form.blade.php` | Form markup for `SubmitTicketForm` |
| `resources/views/livewire/guest/track-ticket-lookup-form.blade.php` | Form markup for `TrackTicketLookupForm` |
| `routes/web.php` | Register `home` (`/`), `tickets.track.lookup` (`/tickets/track`), and signed `tickets.track` (`/tickets/track/{trackingToken}`) |
| `tests/Feature/Guest/CreateGuestTicketTest.php` | Slice 4a unit/feature tests for `CreateGuestTicket` and `TicketStatus::label()` |
| `tests/Feature/Guest/GuestTicketTrackingViewTest.php` | Slice 4b signed URL, anti-oracle, internal-note exclusion, and eager-loading tests |
| `tests/Feature/Guest/SubmitGuestTicketTest.php` | Slice 4c Livewire submit, validation, rate-limit, and landing-page integration tests |
| `tests/Feature/Guest/TrackTicketLookupTest.php` | Slice 4d Livewire lookup, case-insensitivity, anti-enumeration, and lockout tests |
| `docs/plans/helpdesk.md` | Sync Livewire 4 note, § B.4 summary, and § B.5 anti-spoofing claiming contract |

---

### Task 1: Slice 4a — Install Livewire 4, `TicketStatus::label()`, and `CreateGuestTicket` Action

**Files:**
- Modify: `composer.json`, `composer.lock` (via `make composer`)
- Modify: `app/Enums/TicketStatus.php`
- Create: `app/Actions/Tickets/CreateGuestTicket.php`
- Test: `tests/Feature/Guest/CreateGuestTicketTest.php`

**Interfaces:**
- Consumes: `App\Models\Ticket`, `App\Models\Message`, `App\Enums\TicketStatus`, `App\Enums\TicketPriority`
- Produces:
  - `livewire/livewire: ^4.0` installed (`Livewire\Component`, `Livewire\Livewire`)
  - `TicketStatus::label(): string` (`Open`, `In Progress`, `Waiting on Customer`, `Resolved`, `Closed`)
  - `CreateGuestTicket::execute(string $requesterName, string $requesterEmail, string $subject, string $body): Ticket`

- [x] **Step 1: Install `livewire/livewire:^4.0` via Composer**

Run: `make composer cmd="require livewire/livewire:^4.0"`  
Expected: `livewire/livewire` v4.x installed cleanly with exit code 0.

- [x] **Step 2: Write the failing test in `tests/Feature/Guest/CreateGuestTicketTest.php`**

```php
<?php

use App\Actions\Tickets\CreateGuestTicket;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\TicketEvent;
use Illuminate\Support\Str;

it('creates an open medium-priority company-less guest ticket with initial public message and normalized email', function () {
    $ticket = app(CreateGuestTicket::class)->execute(
        requesterName: '  Jane Guest  ',
        requesterEmail: '  JANE.GUEST@Example.com ',
        subject: '  Billing invoice question  ',
        body: '  Could you clarify VAT on my receipt?  ',
    );

    expect($ticket->company_id)->toBeNull()
        ->and($ticket->customer_id)->toBeNull()
        ->and($ticket->assignee_id)->toBeNull()
        ->and($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->status->label())->toBe('Open')
        ->and($ticket->priority)->toBe(TicketPriority::Medium)
        ->and($ticket->requester_name)->toBe('Jane Guest')
        ->and($ticket->requester_email)->toBe('jane.guest@example.com')
        ->and($ticket->subject)->toBe('Billing invoice question')
        ->and(Str::isUuid($ticket->tracking_token))->toBeTrue();

    $messages = $ticket->messages()->get();

    expect($messages)->toHaveCount(1)
        ->and($messages->first()->body)->toBe('Could you clarify VAT on my receipt?')
        ->and($messages->first()->is_internal)->toBeFalse()
        ->and($messages->first()->customer_id)->toBeNull()
        ->and($messages->first()->user_id)->toBeNull()
        ->and(TicketEvent::query()->count())->toBe(0);
});

it('never auto-links a guest ticket to an existing verified customer with the same email', function () {
    Customer::factory()->create(['email' => 'alice@example.com']);

    $ticket = app(CreateGuestTicket::class)->execute(
        requesterName: 'Someone Else',
        requesterEmail: 'ALICE@example.com',
        subject: 'Spoof attempt',
        body: 'Trying to look like verified Alice.',
    );

    expect($ticket->customer_id)->toBeNull()
        ->and($ticket->requester_email)->toBe('alice@example.com');
});
```

- [x] **Step 3: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CreateGuestTicketTest"`  
Expected: FAIL (`Target class [App\Actions\Tickets\CreateGuestTicket] does not exist`).

- [x] **Step 4: Implement `TicketStatus::label()` and `CreateGuestTicket`**

- In `app/Enums/TicketStatus.php`: add `public function label(): string` returning `'Open'`, `'In Progress'`, `'Waiting on Customer'`, `'Resolved'`, `'Closed'` via `match ($this)`.
- In `app/Actions/Tickets/CreateGuestTicket.php`: wrap creation of `Ticket` (`company_id: null`, `customer_id: null`, `assignee_id: null`, `subject: trim($subject)`, `status: TicketStatus::Open`, `priority: TicketPriority::Medium`, `requester_name: trim($requesterName)`, `requester_email: Str::lower(trim($requesterEmail))`, `tracking_token: (string) Str::uuid()`) and initial `Message` (`ticket_id: $ticket->id`, `customer_id: null`, `user_id: null`, `body: trim($body)`, `is_internal: false`) in `DB::transaction(...)` and return `$ticket`.

- [x] **Step 5: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 6: Checkpoint — stop for user review and optional commit**

Summarize Slice 4a changes and verification output. Wait for user OK before Task 2.

---

### Task 2: Slice 4b — Public layout and signed read-only tracking page (`GET /tickets/track/{trackingToken}`)

**Files:**
- Create: `resources/views/layouts/guest-portal.blade.php`
- Create: `app/Http/Controllers/GuestTicketTrackingController.php`
- Create: `resources/views/guest/track-show.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Guest/GuestTicketTrackingViewTest.php`

**Interfaces:**
- Consumes: `TicketStatus::label()` (Task 1), `App\Models\Ticket`, `App\Models\Message`, `'customer'` guard
- Produces:
  - Layout `layouts.guest-portal` (`@yield('title')`, `@yield('content')`, CI-safe `@vite` guard, top nav with `Customer Portal` / `Log in` / `Register` and `@if (Route::has('tickets.track.lookup'))` `Track Ticket`)
  - Route `GET /tickets/track/{trackingToken}` named `tickets.track` with middleware `['signed', 'throttle:30,1']`
  - `GuestTicketTrackingController::show(string $trackingToken): View`

- [x] **Step 1: Write the failing test in `tests/Feature/Guest/GuestTicketTrackingViewTest.php`**

```php
<?php

use App\Enums\TicketStatus;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\URL;

it('rejects unsigned or tampered tracking URLs with 403 even when the token does not exist', function () {
    $ticket = Ticket::factory()->create();

    $this->get("/tickets/track/{$ticket->tracking_token}")->assertForbidden();
    $this->get('/tickets/track/00000000-0000-0000-0000-000000000000')->assertForbidden();

    $signed = URL::signedRoute('tickets.track', ['trackingToken' => '00000000-0000-0000-0000-000000000000']);
    $this->get($signed.'tampered')->assertForbidden();
});

it('returns 404 when a valid signature references an unknown tracking token', function () {
    $signed = URL::signedRoute('tickets.track', ['trackingToken' => '00000000-0000-0000-0000-000000000000']);

    $this->get($signed)->assertNotFound();
});

it('renders public messages with eager-loaded authors, hides internal notes, and supports customer-linked tickets read-only', function () {
    $customer = Customer::factory()->create(['name' => 'Alice Customer']);
    $agent = User::factory()->agent()->create(['name' => 'Bob Support']);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'subject' => 'VPN connection drops',
        'status' => TicketStatus::WaitingCustomer,
        'requester_name' => 'Alice Customer',
        'requester_email' => $customer->email,
    ]);

    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => null,
        'body' => 'Initial guest report before linking.',
        'is_internal' => false,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => $agent->id,
        'body' => 'Internal triage note: check gateway logs.',
        'is_internal' => true,
    ]);
    Message::factory()->create([
        'ticket_id' => $ticket->id,
        'customer_id' => null,
        'user_id' => $agent->id,
        'body' => 'Which OS version are you running?',
        'is_internal' => false,
    ]);

    $signedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    $this->withSession(['created_tracking_token' => $ticket->tracking_token])
        ->get($signedUrl)
        ->assertOk()
        ->assertSee('VPN connection drops')
        ->assertSee('Waiting on Customer')
        ->assertSee($ticket->tracking_token)
        ->assertSee('Initial guest report before linking.')
        ->assertSee('Bob Support')
        ->assertSee('Which OS version are you running?')
        ->assertDontSee('Internal triage note: check gateway logs.')
        ->assertSee('Log in');
});
```

- [x] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=GuestTicketTrackingViewTest"`  
Expected: FAIL (`404` instead of `403` / `Route [tickets.track] not defined`).

- [x] **Step 3: Implement `layouts.guest-portal`, `GuestTicketTrackingController`, `track-show.blade.php`, and `tickets.track` route**

- Create `resources/views/layouts/guest-portal.blade.php` with CI-safe `@vite` check, top header (`Laravel Helpdesk`, `@if (Route::has('tickets.track.lookup'))` `Track Ticket`, `@auth('customer')` `Customer Portal` `@else` `Log in` + `Register`), and main `@yield('content')` container.
- Create `app/Http/Controllers/GuestTicketTrackingController.php` with `public function show(string $trackingToken): View`:
  - `$ticket = Ticket::query()->where('tracking_token', $trackingToken)->firstOrFail();`
  - `$messages = $ticket->messages()->where('is_internal', false)->with(['user', 'customer'])->orderBy('created_at')->orderBy('id')->get();`
  - `return view('guest.track-show', ['ticket' => $ticket, 'messages' => $messages]);`
- Create `resources/views/guest/track-show.blade.php` rendering the optional `session('created_tracking_token') === $ticket->tracking_token` confirmation banner, ticket subject, `$ticket->status->label()`, requester name, tracking code, chronological `$messages` (without any reply form), and the read-only CTA card (`Customer Portal` if `@auth('customer')`, otherwise `Log in` / `Register`).
- In `routes/web.php`: register `Route::get('/tickets/track/{trackingToken}', [GuestTicketTrackingController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->name('tickets.track');`.

- [x] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests green without `LazyLoadingViolationException`; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 4b changes and verification output. Wait for user OK before Task 3.

---

### Task 3: Slice 4c — Public landing page (`GET /`) and `SubmitTicketForm` Livewire component

**Files:**
- Create: `app/Livewire/Guest/SubmitTicketForm.php`
- Create: `resources/views/livewire/guest/submit-ticket-form.blade.php`
- Create: `resources/views/guest/home.blade.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Guest/SubmitGuestTicketTest.php`

**Interfaces:**
- Consumes: `CreateGuestTicket` (Task 1), `layouts.guest-portal` & route `tickets.track` (Task 2)
- Produces:
  - `GET /` named `home` rendering `guest.home` (`<livewire:guest.submit-ticket-form />`)
  - `App\Livewire\Guest\SubmitTicketForm` (`$requesterName`, `$requesterEmail`, `$subject`, `$body`, `submit(CreateGuestTicket $createGuestTicket): void`)

- [x] **Step 1: Write the failing test in `tests/Feature/Guest/SubmitGuestTicketTest.php`**

```php
<?php

use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Livewire\Guest\SubmitTicketForm;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('renders the guest ticket submission form on the home page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('Submit a support ticket')
        ->assertSeeLivewire(SubmitTicketForm::class);
});

it('validates fields without consuming the ticket submission rate limit', function () {
    foreach (range(1, 6) as $attempt) {
        Livewire::test(SubmitTicketForm::class)
            ->set('requesterName', '')
            ->set('requesterEmail', 'not-an-email')
            ->set('subject', '')
            ->set('body', '')
            ->call('submit')
            ->assertHasErrors([
                'requesterName' => 'required',
                'requesterEmail' => 'email',
                'subject' => 'required',
                'body' => 'required',
            ]);
    }

    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Valid Guest')
        ->set('requesterEmail', 'valid@example.com')
        ->set('subject', 'Need help')
        ->set('body', 'My issue details.')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Ticket::query()->count())->toBe(1);
});

it('creates a guest ticket with null customer_id and redirects to its signed tracking URL', function () {
    Customer::factory()->create(['email' => 'existing@example.com']);

    $component = Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Guest Submitter')
        ->set('requesterEmail', 'EXISTING@Example.com')
        ->set('subject', 'Cannot access invoice')
        ->set('body', 'Please help me find my March invoice.')
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = Ticket::query()->sole();
    $expectedSignedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    $component->assertRedirect($expectedSignedUrl);

    expect($ticket->customer_id)->toBeNull()
        ->and($ticket->status)->toBe(TicketStatus::Open)
        ->and($ticket->priority)->toBe(TicketPriority::Medium)
        ->and($ticket->requester_email)->toBe('existing@example.com')
        ->and(session('created_tracking_token'))->toBe($ticket->tracking_token);

    $this->withSession(['created_tracking_token' => $ticket->tracking_token])
        ->get($expectedSignedUrl)
        ->assertOk()
        ->assertSee('Cannot access invoice')
        ->assertSee($ticket->tracking_token);
});

it('throttles after five created guest tickets per minute from the same IP and recovers after decay', function () {
    foreach (range(1, 5) as $attempt) {
        Livewire::test(SubmitTicketForm::class)
            ->set('requesterName', "Guest {$attempt}")
            ->set('requesterEmail', "guest{$attempt}@example.com")
            ->set('subject', "Issue {$attempt}")
            ->set('body', 'Details')
            ->call('submit')
            ->assertHasNoErrors();
    }

    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Guest 6')
        ->set('requesterEmail', 'guest6@example.com')
        ->set('subject', 'Issue 6')
        ->set('body', 'Details')
        ->call('submit')
        ->assertHasErrors(['requesterEmail']);

    expect(Ticket::query()->count())->toBe(5);

    $this->travel(61)->seconds();

    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Guest 6')
        ->set('requesterEmail', 'guest6@example.com')
        ->set('subject', 'Issue 6')
        ->set('body', 'Details')
        ->call('submit')
        ->assertHasNoErrors();

    expect(Ticket::query()->count())->toBe(6);
});
```

- [x] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=SubmitGuestTicketTest"`  
Expected: FAIL (`SubmitTicketForm` class missing / `GET /` still renders default `welcome` view).

- [x] **Step 3: Implement `SubmitTicketForm`, views, and `GET /` route**

- Create `app/Livewire/Guest/SubmitTicketForm.php` extending `Livewire\Component`:
  - Public properties: `string $requesterName = ''`, `string $requesterEmail = ''`, `string $subject = ''`, `string $body = ''`.
  - `rules(): array` (`requesterName`: `required|string|max:255`, `requesterEmail`: `required|string|email|max:255`, `subject`: `required|string|max:255`, `body`: `required|string|max:5000`) and `validationAttributes(): array` (`requesterName => 'name'`, `requesterEmail => 'email'`).
  - `submit(CreateGuestTicket $createGuestTicket): void`:
    - Check `RateLimiter::tooManyAttempts($this->throttleKey(), 5)`; if exceeded, call `$this->addError('requesterEmail', trans('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)]))` and `return`.
    - `$validated = $this->validate();`
    - `RateLimiter::hit($this->throttleKey(), 60);`
    - `$ticket = $createGuestTicket->execute($validated['requesterName'], $validated['requesterEmail'], $validated['subject'], $validated['body']);`
    - `session()->flash('created_tracking_token', $ticket->tracking_token);`
    - `$this->redirect(URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]));`
  - `private function throttleKey(): string` returning `'guest-ticket-submit:'.request()->ip()`.
- Create `resources/views/livewire/guest/submit-ticket-form.blade.php` and `resources/views/guest/home.blade.php` (extending `layouts.guest-portal`, heading `Submit a support ticket`, embedding `<livewire:guest.submit-ticket-form />`).
- In `routes/web.php`: update `Route::get('/', ...)` to `Route::view('/', 'guest.home')->name('home');`.

- [x] **Step 4: Run full tests and QA**

Run: `make test && make qa`  
Expected: PASS (all tests including `ExampleTest` and `CustomerAuthenticationTest` green; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 4c changes and verification output. Wait for user OK before Task 4.

---

### Task 4: Slice 4d — `TrackTicketLookupForm` (`GET /tickets/track`) and canonical plan sync

**Files:**
- Create: `app/Livewire/Guest/TrackTicketLookupForm.php`
- Create: `resources/views/livewire/guest/track-ticket-lookup-form.blade.php`
- Create: `resources/views/guest/track-lookup.blade.php`
- Modify: `routes/web.php`
- Modify: `docs/plans/helpdesk.md`
- Test: `tests/Feature/Guest/TrackTicketLookupTest.php`

**Interfaces:**
- Consumes: `layouts.guest-portal` & route `tickets.track` (Task 2), `App\Models\Ticket`
- Produces:
  - `GET /tickets/track` named `tickets.track.lookup` rendering `guest.track-lookup` (`<livewire:guest.track-ticket-lookup-form />`)
  - `App\Livewire\Guest\TrackTicketLookupForm` (`$requesterEmail`, `$trackingToken`, `lookup(): void`)

- [x] **Step 1: Write the failing test in `tests/Feature/Guest/TrackTicketLookupTest.php`**

```php
<?php

use App\Livewire\Guest\TrackTicketLookupForm;
use App\Models\Ticket;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

it('renders the ticket tracking lookup page and redirects to a signed tracking URL on case-insensitive match', function () {
    $ticket = Ticket::factory()->create([
        'subject' => 'Printer offline on floor 2',
        'requester_email' => 'MixedCase.User@Example.com',
    ]);

    $this->get('/tickets/track')
        ->assertOk()
        ->assertSee('Track your ticket')
        ->assertSeeLivewire(TrackTicketLookupForm::class);

    $expectedSignedUrl = URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]);

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', '  mixedcase.user@example.com  ')
        ->set('trackingToken', "  {$ticket->tracking_token}  ")
        ->call('lookup')
        ->assertHasNoErrors()
        ->assertRedirect($expectedSignedUrl);

    $this->get($expectedSignedUrl)
        ->assertOk()
        ->assertSee('Printer offline on floor 2');
});

it('returns an identical generic error for email or token mismatches and throttles after five failed lookups', function () {
    $ticket = Ticket::factory()->create([
        'requester_email' => 'owner@example.com',
    ]);

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'wrong@example.com')
        ->set('trackingToken', $ticket->tracking_token)
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No ticket found matching that email address and tracking code.');

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'owner@example.com')
        ->set('trackingToken', '00000000-0000-0000-0000-000000000000')
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertSee('No ticket found matching that email address and tracking code.');

    foreach (range(1, 3) as $attempt) {
        Livewire::test(TrackTicketLookupForm::class)
            ->set('requesterEmail', "miss{$attempt}@example.com")
            ->set('trackingToken', '00000000-0000-0000-0000-000000000000')
            ->call('lookup')
            ->assertHasErrors(['trackingToken']);
    }

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'owner@example.com')
        ->set('trackingToken', $ticket->tracking_token)
        ->call('lookup')
        ->assertHasErrors(['trackingToken'])
        ->assertNoRedirect();

    $this->travel(61)->seconds();

    Livewire::test(TrackTicketLookupForm::class)
        ->set('requesterEmail', 'owner@example.com')
        ->set('trackingToken', $ticket->tracking_token)
        ->call('lookup')
        ->assertHasNoErrors();
});
```

- [x] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=TrackTicketLookupTest"`  
Expected: FAIL (`404` on `/tickets/track` and missing `TrackTicketLookupForm`).

- [x] **Step 3: Implement `TrackTicketLookupForm`, views, route, and `docs/plans/helpdesk.md` sync**

- Create `app/Livewire/Guest/TrackTicketLookupForm.php` extending `Livewire\Component`:
  - Public properties: `string $requesterEmail = ''`, `string $trackingToken = ''`.
  - `rules(): array` (`requesterEmail`: `required|string|email|max:255`, `trackingToken`: `required|string|max:100`) and `validationAttributes(): array` (`requesterEmail => 'email'`, `trackingToken => 'tracking code'`).
  - `lookup(): void`:
    - If `RateLimiter::tooManyAttempts($this->throttleKey(), 5)`, add `trans('auth.throttle', ...)` error on `trackingToken` and `return`.
    - `$this->validate();`
    - `$email = Str::lower(trim($this->requesterEmail));` and `$token = trim($this->trackingToken);`
    - `$ticket = Ticket::query()->where('tracking_token', $token)->whereRaw('LOWER(requester_email) = ?', [$email])->first();`
    - If `$ticket === null`: `RateLimiter::hit($this->throttleKey(), 60); $this->addError('trackingToken', 'No ticket found matching that email address and tracking code.'); return;`
    - `RateLimiter::clear($this->throttleKey());`
    - `$this->redirect(URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]));`
  - `private function throttleKey(): string` returning `'guest-ticket-lookup:'.request()->ip()`.
- Create `resources/views/livewire/guest/track-ticket-lookup-form.blade.php` and `resources/views/guest/track-lookup.blade.php` (extending `layouts.guest-portal`, heading `Track your ticket`, embedding `<livewire:guest.track-ticket-lookup-form />`).
- In `routes/web.php`: register `Route::view('/tickets/track', 'guest.track-lookup')->name('tickets.track.lookup');` above `/tickets/track/{trackingToken}`.
- In `docs/plans/helpdesk.md`:
  - Update "Livewire 3" references to "Livewire 4" (Laravel 13 + Filament v5 compatible).
  - Update § B.4 with the Impl 4 deliverables (Livewire 4 submit + lookup forms with IP `RateLimiter`, `CreateGuestTicket` Action with `customer_id = null`, signed read-only `/tickets/track/{trackingToken}` view) and link to `docs/superpowers/plans/2026-12-22-impl-4-guest-portal.md`.
  - Update § B.5 linking rule to document that claiming a guest ticket to a customer account requires a verified `Customer` with matching email **plus** possession of `tracking_token` (rotating `tracking_token` on claim).

- [x] **Step 4: Run full test suite and QA gate**

Run: `make test && make qa`  
Expected: PASS (full Pest suite green; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Final checkpoint — stop for user review and optional commit**

Summarize Slice 4d and overall Impl 4 completion (including final review findings and manual browser check notes). Wait for user OK.
