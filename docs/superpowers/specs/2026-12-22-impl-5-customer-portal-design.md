# Impl 5 — Customer portal — design

Date: 2026-12-22  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.5  
Related: [`2026-12-18-impl-2-domain-model-design.md`](./2026-12-18-impl-2-domain-model-design.md), [`2026-12-21-impl-3-auth-and-roles-design.md`](./2026-12-21-impl-3-auth-and-roles-design.md), [`2026-12-22-impl-4-guest-portal-design.md`](./2026-12-22-impl-4-guest-portal-design.md)

## Intent and Why

Impl 3 delivered verified `Customer` authentication (`auth:customer` + `verified`) with a temporary placeholder at `GET /portal`, and Impl 4 delivered public guest ticket submission and read-only signed tracking (`customer_id = null`). Impl 5 replaces the `/portal` placeholder with the full authenticated customer workspace so a verified customer can:

1. View and filter their own tickets (`All` / `Open` / `Resolved & Closed`), sorted by most recent activity.
2. Create a new ticket directly under their account (automatically inheriting `customer->company_id`).
3. Open any of their tickets, read the public conversation thread (`is_internal = false`), and post replies at any stage — automatically moving `waiting_customer` or `resolved` tickets back to `in_progress` and reopening `closed` tickets to `open`.
4. Safely claim an earlier guest ticket (`customer_id = null`) submitted under the same email address by proving possession of its `tracking_token`, after which the ticket belongs exclusively to `/portal` and is no longer viewable via public guest tracking links.

## Goals, Non-Goals, and Anti-Goals

### Goals

- Replace the `GET /portal` placeholder (`portal.home`) with an authenticated customer portal shell (`layouts.customer-portal`) and a Livewire 4 ticket list (`CustomerTicketsList`) supporting `All`, `Open` (`Ticket::scopeOpen`), and `Resolved & Closed` (`Ticket::scopeClosed`) filters ordered by latest activity (`updated_at` desc).
- Allow verified customers to create new tickets (`GET /portal/tickets/create`, `CreateTicketForm` + `CreateCustomerTicket` Action) that automatically inherit `$customer->company_id` (`null` when unassigned) and default to `TicketStatus::Open` / `TicketPriority::Medium`.
- Allow verified customers to view their own ticket threads (`GET /portal/tickets/{ticket}`, enforced via `TicketPolicy::view`) and reply (`TicketThread` + `AddCustomerReply` Action, enforced via `TicketPolicy::reply`), hiding all `is_internal = true` messages and applying **Version B** status transitions via `TransitionTicketStatus`:
  - `waiting_customer` → `in_progress`
  - `resolved` → `in_progress`
  - `closed` → `open`
  - `open` and `in_progress` → unchanged (touching `tickets.updated_at`).
- Allow verified customers to claim unclaimed guest tickets (`customer_id = null`) matching their verified email address + `tracking_token` (`ClaimGuestTicket` Action), both from a `ClaimTicketForm` widget in `/portal` and via a one-click *"Claim to my account"* button when viewing their unclaimed guest ticket at `/tickets/track/{trackingToken}`. Claiming assigns `customer_id = $customer->id`, inherits `$customer->company_id` when `ticket.company_id` is `null`, and rotates `tracking_token`.
- Unify guest vs. customer tracking visibility: tickets with `customer_id !== null` are **not** publicly viewable via `/tickets/track` lookup or `/tickets/track/{trackingToken}` (signed-in ticket owner visiting an old link redirects to `/portal/tickets/{ticket}`; everyone else sees a generic *"Log in to Customer Portal"* notice with zero ticket content exposed).
- Record in `docs/plans/helpdesk.md` § B.6 that Admin assignment/change of `customer.company_id` in Filament (Impl 6) will synchronize `company_id` across all of that customer's tickets (clearing `assignee_id` if an assigned agent does not serve the new company).

### Non-Goals

- **No customer-facing UI or endpoint to view/change `company_id` or trigger company-ticket synchronization** (user decision: company assignment and `company_id` propagation across existing customer tickets belong strictly to Admin in Impl 6).
- **No staff Filament UI** (deferred to Impl 6).
- **No file attachments, outbound email notifications, or `ticket_events` writers** (deferred to Impl 7).
- **No full-text search or priority selector for customers** (simple status-tab filtering only; priority defaults to `Medium`).

### Anti-Goals (failures even if code runs)

- Allowing Customer A to view or reply to Customer B's ticket, or an unverified `Customer` to access any `/portal*` route or Livewire mutation.
- Exposing `messages.is_internal = true` anywhere in the customer portal.
- Allowing public `/tickets/track` lookup or `/tickets/track/{trackingToken}` to display subject, status, requester, or messages of any ticket where `customer_id !== null`.
- Claiming a guest ticket whose normalized `requester_email` does not match the signed-in verified customer's normalized email, or leaking via error messages whether a `tracking_token` exists under a different email.
- Violating `Model::preventLazyLoading()` on ticket lists or threads, failing PHPMD `CamelCasePropertyName` on Livewire properties, or crashing in CI when `public/build/manifest.json` is absent.

## Constraints

- **Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.4`), Blade + Tailwind CSS v4, Pest 5 + Pint + Larastan (level 5) + PHPMD (`make qa`).
- **Livewire conventions:** PHP class-based components under `app/Livewire/Portal/` with `camelCase` public properties + native `rules()`, re-authorizing `Gate::forUser($customer)->authorize(...)` on Livewire action calls as well as initial route/mount loads.
- **CI Vite safety:** Guard `@vite(['resources/css/app.css', 'resources/js/app.js'])` in `layouts/customer-portal.blade.php` with `file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))`.
- **Process:** No `git` commands run by the agent; small testable slices with checkpoints after each slice; English repo surface.

## Approaches Considered

### Approach 1 (Selected): Explicit Domain Actions + Blade Views (`@extends`) with Embedded Livewire 4 Class Components

Implement `CreateCustomerTicket`, `AddCustomerReply` (delegating transitions to `TransitionTicketStatus`), and `ClaimGuestTicket` as transactional Actions in `app/Actions/Tickets/`, keep `layouts.customer-portal` consistent with `layouts.customer-auth` and `layouts.guest-portal` (`@extends` + `@yield('content')`), and embed focused Livewire 4 class components (`CustomerTicketsList`, `ClaimTicketForm`, `CreateTicketForm`, `TicketThread`) inside authorized controller/Blade pages. Defer Admin `customer.company_id` synchronization (and observer vs. Filament action choice) cleanly to Impl 6.

- **Pros:** 100% consistent with Impl 2–4 layout and Action patterns; no premature `CustomerObserver` before Admin company assignment exists in Impl 6 (YAGNI); clean separation between HTTP route authorization (`TicketPolicy`) and reactive Livewire widgets; full PHPStan level 5 and PHPMD coverage across `app/`.
- **Cons:** Thin controller + wrapper Blade view per portal page (~3 small views).

### Approach 2: Full-Page Routed Livewire Components + `CustomerObserver` in Impl 5

Route `/portal*` directly to full-page Livewire component classes via `#[Layout(...)]` (`{{ $slot }}`) and attach a `CustomerObserver` now to sync `tickets.company_id`.

- **Pros:** Fewer wrapper Blade files and automatic `company_id` sync on `$customer->update(...)`.
- **Cons:** Mixes `{{ $slot }}` and `@yield('content')` layout conventions across the repo and introduces `CustomerObserver` one milestone before Admin customer-company editing exists.

### Approach 3: Hybrid Blade + Embedded Livewire 4 + `#[ObservedBy(CustomerObserver::class)]` in Impl 5

Keep Approach 1's UI and Actions while adding `SyncCustomerCompanyTickets` + `CustomerObserver` during Impl 5.

- **Pros:** Ready in advance for Filament's default `EditRecord` in Impl 6.
- **Cons:** User decided to move Admin `company_id` synchronization to Impl 6 so Impl 5 stays strictly focused on customer-portal capabilities; without that piece, Approach 3 collapses cleanly into Approach 1.

**Decision:** User selected **Approach 1** (with Admin `company_id` synchronization deferred to Impl 6, Version B status transitions on customer reply, `company_id` inheritance on ticket create/claim, and retiring public guest tracking visibility once `customer_id !== null`).

---

## Detailed Design

### 1. User-Decided Decisions

1. **Portal home & filters:** After login, `/portal` shows the customer's own tickets with simple status filters (`All`, `Open`, `Resolved & Closed`) and a button to create a new ticket or open an existing thread.
2. **Always-open customer reply + Version B status transitions:** Customers can reply to their own ticket in any status. Replies transition `waiting_customer` → `in_progress`, `resolved` → `in_progress`, and `closed` → `open`, leaving `open` and `in_progress` unchanged.
3. **`company_id` inheritance & scope boundary:** New and newly claimed tickets inherit `$customer->company_id`. Customers never see or edit company assignment in `/portal`; Admin assignment/change of `customer.company_id` (updating all of that customer's tickets — Option 2) is scheduled for Impl 6.
4. **Claiming UX & retiring guest tracking on owned tickets:** Customers can claim an unclaimed guest ticket via `tracking_token` in `/portal` or via a one-click button on `/tickets/track/{trackingToken}` when signed in with the matching verified email. Once a ticket has `customer_id !== null` (created in `/portal` or claimed), its content is no longer viewable via public `/tickets/track` or `/tickets/track/{trackingToken}`.
5. **Architecture (Approach 1):** Explicit transactional Actions + `@extends('layouts.customer-portal')` Blade pages + class-based Livewire 4 components in `app/Livewire/Portal/`.

### 2. Domain Actions (`app/Actions/Tickets/`)

#### `CreateCustomerTicket`

- **Signature:** `public function execute(Customer $customer, string $subject, string $body): Ticket`
- **Behavior (`DB::transaction`):**
  - Creates `Ticket`:
    - `company_id => $customer->company_id`
    - `customer_id => $customer->id`
    - `assignee_id => null`
    - `subject => trim($subject)`
    - `status => TicketStatus::Open`
    - `priority => TicketPriority::Medium`
    - `requester_name => $customer->name`
    - `requester_email => EmailAddress::normalize($customer->email)`
    - `tracking_token => (string) Str::uuid()`
  - Creates initial public `Message` (`ticket_id => $ticket->id`, `customer_id => $customer->id`, `user_id => null`, `body => trim($body)`, `is_internal => false`).
  - Returns `$ticket`.

#### `AddCustomerReply`

- **Signature:** `public function execute(Customer $customer, Ticket $ticket, string $body): Message`
- **Dependencies:** `TransitionTicketStatus`
- **Behavior (`DB::transaction`):**
  - Creates `Message` (`ticket_id => $ticket->id`, `customer_id => $customer->id`, `user_id => null`, `body => trim($body)`, `is_internal => false`).
  - Resolves Version B target status from `$ticket->status`:
    - `TicketStatus::WaitingCustomer`, `TicketStatus::Resolved` → `$this->transitionTicketStatus->execute($ticket, TicketStatus::InProgress)`
    - `TicketStatus::Closed` → `$this->transitionTicketStatus->execute($ticket, TicketStatus::Open)`
    - `TicketStatus::Open`, `TicketStatus::InProgress` → `$ticket->touch()` (bumps `updated_at` so the ticket rises to the top of `/portal`).
  - Returns `$message`.

#### `ClaimGuestTicket`

- **Signature:** `public function execute(Customer $customer, string $trackingToken): ?Ticket`
- **Behavior (`DB::transaction`):**
  - Returns `null` immediately if `! $customer->hasVerifiedEmail()` or `trim($trackingToken) === ''`.
  - Queries `$ticket = Ticket::query()->where('tracking_token', trim($trackingToken))->whereNull('customer_id')->lockForUpdate()->first()`.
  - If `$ticket === null`: returns `null`.
  - If `EmailAddress::normalize($ticket->requester_email) !== EmailAddress::normalize($customer->email)`: returns `null`.
  - Updates `$ticket`:
    - `customer_id => $customer->id`
    - `company_id => $ticket->company_id ?? $customer->company_id`
    - `tracking_token => (string) Str::uuid()` (rotates token on claim).
  - Returns `$ticket->refresh()`.

### 3. Routes, Layout, and Guest Tracking Adjustments

*(Agent calls noted below where not explicitly specified by the user.)*

- **Portal routes (`routes/customer_portal.php`, required from `routes/web.php`, grouped under `middleware(['auth:customer', 'verified'])`):**
  - `GET /portal` (`portal.home` — replaces the placeholder `Route::view('portal', 'portal.home')` in `routes/customer_auth.php`, preserving the `portal.home` route name): `CustomerPortalController::index` → `resources/views/portal/index.blade.php`.
  - `GET /portal/tickets/create` (`portal.tickets.create`): `CustomerPortalController::create` (`Gate::forUser($customer)->authorize('create', Ticket::class)`) → `resources/views/portal/create.blade.php`.
  - `GET /portal/tickets/{ticket}` (`portal.tickets.show`): `CustomerPortalController::show` (`Gate::forUser($customer)->authorize('view', $ticket)`) → `resources/views/portal/show.blade.php`.
  - `POST /portal/tickets/claim` (`portal.tickets.claim`, `middleware('throttle:6,1')`): `CustomerTicketClaimController::store` — handles the one-click *"Claim to my account"* form posted from `/tickets/track/{trackingToken}`, redirecting on success to `route('portal.tickets.show', $ticket)` with flash status `'Ticket claimed to your account.'` (or `abort(403)` if not claimable by the current customer).
- **Portal layout (`resources/views/layouts/customer-portal.blade.php`, Agent call):**
  - Clean Tailwind CSS v4 portal header (`My Tickets` → `route('portal.home')`, `New Ticket` → `route('portal.tickets.create')`, signed-in customer name and email — displaying `$customer->email` preserves `CustomerAuthenticationTest` assertions on `GET /portal` — and `Log out` POST form to `route('logout')`), CI-safe `@vite` guard, flash `session('status')` banner, and `@yield('content')`.
- **Guest tracking adjustments for `customer_id !== null`:**
  - `TrackTicketLookupForm` (`app/Livewire/Guest/TrackTicketLookupForm.php`): add `->whereNull('customer_id')` to the lookup query so customer-owned tickets return the standard generic not-found message.
  - `GuestTicketTrackingController::show` (`app/Http/Controllers/GuestTicketTrackingController.php`):
    - If `$ticket->customer_id !== null`:
      - If `Auth::guard('customer')->user()` is a verified `Customer` with `id === $ticket->customer_id`, redirect to `route('portal.tickets.show', $ticket)`.
      - Otherwise render `resources/views/guest/track-claimed.blade.php` (exposing **zero** ticket details — only a notice that this ticket belongs to a customer account and a link to `route('login')`).
    - If `$ticket->customer_id === null`:
      - Compute `$canClaim = $currentCustomer instanceof Customer && $currentCustomer->hasVerifiedEmail() && EmailAddress::normalize($currentCustomer->email) === EmailAddress::normalize($ticket->requester_email)`.
      - When `$canClaim` is `true`, `track-show.blade.php` displays a `POST` form to `route('portal.tickets.claim')` (with hidden `tracking_token`) labeled *"Claim ticket to my account & reply"*.
  - Update `tests/Feature/Guest/GuestTicketTrackingViewTest.php` (which tested the superseded Impl 4 read-only-when-linked behavior) so guest thread rendering tests `customer_id = null` and customer-owned tickets assert hidden content / owner redirect.

### 4. Livewire 4 Portal Components (`app/Livewire/Portal/`)

All components resolve the active verified customer via `$customer = Auth::guard('customer')->user()` (`abort_unless($customer instanceof Customer, 403)`), use `camelCase` public properties for PHPMD compliance, and trim inputs before `$this->validate()`.

#### `CustomerTicketsList`

- **Properties:** `string $statusFilter = 'all'` (`'all' | 'open' | 'closed'`), uses `Livewire\WithPagination`.
- **Filter switching:** `setStatusFilter(string $filter): void` (or `updatedStatusFilter()`): normalizes unknown values to `'all'` and calls `$this->resetPage()`.
- **Query (`render()`):**
  - `Gate::forUser($customer)->authorize('viewAny', Ticket::class);`
  - `Ticket::query()->where('customer_id', $customer->id)` + `->open()` when `'open'` or `->closed()` when `'closed'`, ordered by `orderByDesc('updated_at')->orderByDesc('id')`, `paginate(10)`.
  - Renders subject (linking to `route('portal.tickets.show', $ticket)`), `$ticket->status->label()`, and relative/formatted `updated_at` + empty-state message when no tickets match.

#### `ClaimTicketForm`

- **Properties:** `string $trackingToken = ''`.
- **`rules()` & `validationAttributes()`:** `trackingToken` → `['required', 'string', 'max:100']` (`'tracking code'`).
- **Rate limiting (Agent call):** Key `'customer-ticket-claim:'.$customer->id`, max **5 failed claim attempts per 60 seconds** (decays naturally, not cleared on success). Throttle message: `"Too many claim attempts. Please try again in {$seconds} seconds."`
- **`claim(ClaimGuestTicket $claimGuestTicket): void`:**
  - Checks rate limit, trims `$this->trackingToken`, validates, calls `$claimGuestTicket->execute($customer, $this->trackingToken)`.
  - On `null`: `RateLimiter::hit($key, 60)` and `$this->addError('trackingToken', 'No unclaimed guest ticket matching your account email was found for that tracking code.')`.
  - On `Ticket`: flashes `'status' => 'Ticket claimed to your account.'` and `$this->redirect(route('portal.tickets.show', $ticket))`.

#### `CreateTicketForm`

- **Properties:** `string $subject = ''`, `string $body = ''`.
- **`rules()`:** `subject` → `['required', 'string', 'max:255']`, `body` → `['required', 'string', 'max:5000']`.
- **Rate limiting (Agent call):** Key `'customer-ticket-create:'.$customer->id`, max **5 created tickets per 60 seconds** (hit after validation passes). Throttle message on `subject`: `"Too many ticket submissions. Please try again in {$seconds} seconds."`
- **`submit(CreateCustomerTicket $createCustomerTicket): void`:**
  - `Gate::forUser($customer)->authorize('create', Ticket::class);`
  - Checks rate limit, trims `$this->subject` and `$this->body`, validates, hits rate limiter, calls `$createCustomerTicket->execute($customer, $this->subject, $this->body)`, flashes `'status' => 'Your ticket has been created.'`, and redirects to `route('portal.tickets.show', $ticket)`.

#### `TicketThread`

- **Properties:** `#[Locked] public Ticket $ticket`, `public string $body = ''`.
- **`mount(Ticket $ticket): void`:** `Gate::forUser($customer)->authorize('view', $ticket); $this->ticket = $ticket;`
- **`rules()` & `validationAttributes()`:** `body` → `['required', 'string', 'max:5000']` (`'reply'`).
- **Rate limiting (Agent call):** Key `'customer-ticket-reply:'.$customer->id`, max **10 replies per 60 seconds** (hit after validation passes). Throttle message on `body`: `"Too many replies. Please try again in {$seconds} seconds."`
- **`submitReply(AddCustomerReply $addCustomerReply): void`:**
  - `Gate::forUser($customer)->authorize('reply', $this->ticket);`
  - Checks rate limit, trims `$this->body`, validates, hits rate limiter, calls `$addCustomerReply->execute($customer, $this->ticket, $this->body)`, resets `$this->body = ''`, refreshes `$this->ticket->refresh()`, and flashes/sets inline confirmation.
- **`render()`:**
  - `Gate::forUser($customer)->authorize('view', $this->ticket);`
  - Loads `$messages = $this->ticket->messages()->where('is_internal', false)->with(['user', 'customer'])->orderBy('created_at')->orderBy('id')->get();`
  - Displays ticket header (`subject`, `$this->ticket->status->label()`, timestamps), chronological public messages (staff `Support` badge when `$message->user` is set, customer name when `$message->customer` is set, `$this->ticket->requester_name` for an original pre-claim guest message), and the reply form.

### 5. Canonical Plan Sync (`docs/plans/helpdesk.md`)

- Update § B.5 with the completed Impl 5 summary and plan link.
- Update § B.6 (Company panel — Filament) to add: *"Manage customer company assignment (Admin): updating `customer.company_id` propagates the new `company_id` to all of that customer's tickets and clears `assignee_id` if the assigned agent does not serve the new company."*

### 6. What Is Left to the Builder / Implementation Plan

- Exact Tailwind v4 styling of filter tabs, claim card, and thread cards in `resources/views/portal/` and `resources/views/livewire/portal/`, plus removal of the superseded `resources/views/portal/home.blade.php` placeholder once `portal/index.blade.php` replaces `portal.home`.
- Slice decomposition (ordered so `portal.tickets.show` exists before create/claim redirect to it: **5a** `CreateCustomerTicket`, `AddCustomerReply`, `ClaimGuestTicket` Actions + tests → **5b** `layouts.customer-portal`, `/portal` `CustomerTicketsList` filters + `/portal/tickets/{ticket}` `TicketThread` view & reply transitions + tests → **5c** `/portal/tickets/create` `CreateTicketForm` + tests → **5d** `ClaimTicketForm` in `/portal`, one-click claim + `customer_id !== null` retirement on `/tickets/track*`, `docs/plans/helpdesk.md` sync & full `make qa` / `make test`).
