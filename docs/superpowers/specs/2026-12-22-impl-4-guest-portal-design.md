# Impl 4 — Guest portal — design

Date: 2026-12-22  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.4  
Related: [`2026-12-18-impl-2-domain-model-design.md`](./2026-12-18-impl-2-domain-model-design.md), [`2026-12-21-impl-3-auth-and-roles-design.md`](./2026-12-21-impl-3-auth-and-roles-design.md), [`2026-12-18-laravel-mechanisms-map-design.md`](./2026-12-18-laravel-mechanisms-map-design.md)

## Intent and Why

Impl 4 delivers the public entry point of the MVP happy path: an anonymous visitor lands on the helpdesk home page, submits a support ticket without creating an account (protected by rate limiting), receives a unique `tracking_token` and signed tracking URL, and checks the ticket's status and public staff replies on a read-only tracking page — including returning later via an *email + tracking code* lookup form.

Keeping guest tracking **read-only** and keeping `tickets.customer_id = null` on all guest submissions prevents two real-world helpdesk abuses before email delivery (Impl 7) and customer account claiming (Impl 5) exist:
1. **Account spoofing toward staff:** an unauthenticated visitor typing an existing customer's email address cannot make their ticket appear to agents as an authenticated customer submission.
2. **Thread snooping / impersonation replies:** someone entering another person's email cannot post follow-up messages as that person, nor automatically inject a ticket they hold a `tracking_token` for into the real customer's `/portal` inbox.

## Goals, Non-Goals, and Anti-Goals

### Goals

- Install **Livewire 4 (`livewire/livewire: ^4.0`)**, which is the current release line compatible with **Laravel 13 (`^13.17`)** and **Filament v5** (scheduled for Impl 6).
- Replace the default Laravel welcome screen on `GET /` with the public helpdesk portal landing page hosting the Livewire guest ticket submission form and clear navigation to ticket status lookup and customer login/registration (`/portal` when signed in as `customer`).
- Encapsulate guest ticket + initial message creation in a transactional domain Action (`App\Actions\Tickets\CreateGuestTicket`) that always sets `customer_id = null`, `company_id = null`, `status = TicketStatus::Open`, and `priority = TicketPriority::Medium`.
- Provide **Variant B1** guest tracking:
  1. Immediate redirect after submission to a cryptographically signed tracking URL (`GET /tickets/track/{trackingToken}` with `signed` middleware) showing a confirmation banner with the raw `tracking_token` so the guest can save either the code or the signed link.
  2. A dedicated Livewire *"Track your ticket"* lookup form (`GET /tickets/track`) requiring **both** `requester_email` and `tracking_token` (rate-limited), which upon exact match redirects to a fresh `URL::signedRoute(...)` for that ticket.
- Render the tracking view **read-only** (ticket status, priority/timestamps, public messages where `is_internal = false` with eager-loaded authors, and a CTA to log in or register as a verified customer to reply in Impl 5). Keep the signed tracking view working read-only even if `customer_id` is attached on the ticket.
- Record the agreed anti-spoofing ticket-claiming rule in `docs/plans/helpdesk.md` § B.5 for Impl 5 (claiming a guest ticket to a customer account will require a verified `Customer` with matching email **plus** possession of `tracking_token`, rotating `tracking_token` on claim).

### Non-Goals

- **No guest replies on the tracking page** (user decision: Option B — read-only tracking for guests; thread replies require an authenticated verified customer in Impl 5).
- **No double-opt-in email confirmation before opening a guest ticket** (user decision: Path 1 — tickets open immediately behind rate limiting; outbound confirmation/reply emails via Redis queue → Mailpit land in Impl 7).
- **No file attachments on guest submit or tracking** (deferred to Impl 7).
- **No writing `ticket_events` rows yet** (deferred to Impl 7, consistent with Impl 2).
- **No guest-to-customer ticket claiming UI yet** (belongs to Impl 5; only documented in `helpdesk.md` now so the security contract carries forward).

### Anti-Goals (failures even if code runs)

- Auto-setting `tickets.customer_id` on an unauthenticated guest submission when a `Customer` happens to have that email address.
- Exposing internal staff notes (`messages.is_internal = true`) on the guest tracking page.
- Allowing raw `/tickets/track/{trackingToken}` access **without** a valid cryptographic URL signature (which would bypass the `requester_email` check of the lookup form whenever a raw token leaks).
- Leaking whether a `tracking_token` or `requester_email` exists individually (unsigned/tampered URLs must fail before DB lookup, and lookup mismatches must return one generic error).
- Triggering `LazyLoadingViolationException` when rendering message authors on a tracked ticket thread, or crashing in CI when `public/build/manifest.json` is absent.

## Constraints

- **Framework & packages:** Laravel 13 (`laravel/framework: ^13.17`), PHP 8.5-fpm (Docker Compose), `livewire/livewire: ^4.0`, Tailwind CSS v4 + Vite, Pest 5 + Pint + Larastan (level 5) + PHPMD (`make qa`).
- **Static analysis visibility:** Use PHP class-based Livewire components in `app/Livewire/Guest/` with Blade views in `resources/views/livewire/guest/` (do not use single-file/Volt Blade components that bypass PHPStan and PHPMD on `app/`).
- **Validation convention:** Per `laravel-mechanisms-map-design.md`, Livewire components use native `rules()` validation (not artificial `FormRequest` wrappers).
- **CI Vite safety:** Guard `@vite(['resources/css/app.css', 'resources/js/app.js'])` with `file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))` in the guest portal layout because `.github/workflows/ci.yml` runs Pest without a Node build.
- **Process:** No `git` commands run by the agent; small slices with execution checkpoints for user review/commit; repo surface in English.

## Approaches Considered

### Approach 1 (Selected): Livewire 4 Form Components + Cryptographically Signed Read-Only Tracking Route + `CreateGuestTicket` Action

Use `CreateGuestTicket` (`DB::transaction`) for persistence, two class-based Livewire 4 components (`SubmitTicketForm` and `TrackTicketLookupForm`) with native `rules()` and IP `RateLimiter` protection, and a classic read-only `GuestTicketTrackingController` (`GET /tickets/track/{trackingToken}`) protected by Laravel's `'signed'` middleware. Both form components redirect on success to `URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token])`.

- **Pros:** Unifies direct tracking links (post-submit now, and email links in Impl 7) with the *email + token* lookup form under one stateless cryptographic check (`middleware('signed')`); raw token alone cannot open `/tickets/track/{trackingToken}` without either a valid HMAC signature or proving the matching `requester_email` in the lookup form; avoids Livewire state overhead on a purely read-only thread page; 100% covered by Larastan level 5 and PHPMD.
- **Cons:** Bookmarkable tracking URLs include `?signature=...` (guests who write down only the short UUID use the *email + token* lookup form at `/tickets/track`).

### Approach 2: Full-Page Livewire Components Everywhere + Unsigned `/tickets/track/{trackingToken}`

Mount submit, lookup, and thread view all as full-page Livewire components, authorizing the thread view solely by possession of the UUID `tracking_token` in the URL without `signed` middleware.

- **Pros:** Shorter URL and uniform Livewire routing for all three screens.
- **Cons:** Drops *signed tracking* from `helpdesk.md`, lets anyone with a raw `tracking_token` bypass the `requester_email` check by typing `/tickets/track/{token}` directly, and loads Livewire state on a static read-only page.

### Approach 3: Session-Authorized `/tickets/track/{trackingToken}`

Keep `/tickets/track/{trackingToken}` unsigned, storing authorized ticket IDs in the browser session after submit or lookup and redirecting new sessions back to the lookup form.

- **Pros:** Short URL and forces email re-entry when a session expires.
- **Cons:** Bookmarked links break whenever the session expires, and Impl 7 email links would still require adding `signed` URLs later, creating two parallel authorization mechanisms for one page.

**Decision:** User selected **Approach 1** (with read-only guest tracking, Variant B1 direct signed link + *email + token* lookup form, Path 1 immediate `open` ticket without double-opt-in email gate, default `Medium` priority, and strict `customer_id = null` on guest submissions).

---

## Detailed Design

### 1. User-Decided Decisions

1. **Read-only guest tracking (Option B):** Guests can view status and public thread messages via their tracking link/code, while posting replies requires signing into a verified customer account (Impl 5).
2. **Return access (Variant B1):** Provide both a direct signed tracking URL after submission and a *"Check ticket status"* lookup form requiring `requester_email` + `tracking_token`.
3. **Linked ticket visibility (Option 1):** Even if a ticket has `customer_id !== null` (e.g., demo data or before token rotation on claim), a valid signed tracking URL (or valid *email + token* lookup) continues to display the read-only status/thread view for that single ticket with a CTA to sign in to reply.
4. **Immediate open ticket (Path 1):** Submitting the guest form creates an `open` ticket immediately behind rate limiting; email notifications belong to Impl 7.
5. **Anti-spoofing identity separation:** Guest form submissions **always** set `customer_id = null` (never auto-pairing by email) and default `priority` to `TicketPriority::Medium`. Impl 5 claiming will require verified matching email **plus** `tracking_token`.
6. **Technical architecture (Approach 1):** Livewire 4 class components for the two interactive forms + `CreateGuestTicket` Action + `'signed'` read-only controller/Blade view for the tracked thread.

### 2. Routes and Public Layout

*(Agent calls noted below where not explicitly specified by the user.)*

- **Routes (`routes/web.php`, Agent call):**
  - `GET /` (`home`): renders `resources/views/guest/home.blade.php` containing `<livewire:guest.submit-ticket-form />` and a link to `route('tickets.track.lookup')`.
  - `GET /tickets/track` (`tickets.track.lookup`): renders `resources/views/guest/track-lookup.blade.php` containing `<livewire:guest.track-ticket-lookup-form />`.
  - `GET /tickets/track/{trackingToken}` (`tickets.track`): handled by `GuestTicketTrackingController::show(string $trackingToken)`, protected by `middleware(['signed', 'throttle:30,1'])`.
    - *Why `string $trackingToken` instead of `{ticket:tracking_token}` route-model binding:* Laravel's `SubstituteBindings` runs in the `web` group; resolving `Ticket` inside the controller **after** `'signed'` middleware runs guarantees that any unsigned or tampered request receives `403 Forbidden` without touching the database or leaking whether `trackingToken` exists (`404` vs `403`).
- **Public layout (`resources/views/layouts/guest-portal.blade.php`, Agent call):**
  - Shared Tailwind CSS v4 header/container layout with CI-safe `@vite` guard.
  - Header nav links:
    - Brand (`Laravel Helpdesk` → `route('home')`)
    - `Submit a Ticket` (`route('home')`)
    - `Track Ticket` (`route('tickets.track.lookup')`)
    - Customer auth actions: `@auth('customer')` → `Customer Portal` (`route('portal.home')`); `@else` → `Log in` (`route('login')`) & `Register` (`route('register')`).

### 3. Domain Action: `App\Actions\Tickets\CreateGuestTicket`

- **Signature:**
  ```php
  public function execute(
      string $requesterName,
      string $requesterEmail,
      string $subject,
      string $body,
  ): Ticket
  ```
- **Behavior:**
  - Runs inside `DB::transaction(...)`.
  - Normalizes `$requesterEmail = Str::lower(trim($requesterEmail))` and trims `$requesterName`, `$subject`, `$body`.
  - Creates `Ticket`:
    - `company_id => null`
    - `customer_id => null`
    - `assignee_id => null`
    - `subject => $subject`
    - `status => TicketStatus::Open`
    - `priority => TicketPriority::Medium`
    - `requester_name => $requesterName`
    - `requester_email => $requesterEmail`
    - `tracking_token => (string) Str::uuid()`
  - Creates initial public `Message`:
    - `ticket_id => $ticket->id`
    - `customer_id => null`
    - `user_id => null`
    - `body => $body`
    - `is_internal => false`
  - Returns `$ticket`.

### 4. Livewire 4 Components and Rate Limiting

#### `App\Livewire\Guest\SubmitTicketForm`

- **Public properties (`camelCase` — Agent call to satisfy PHPMD `CamelCasePropertyName` in `rulesets/controversial.xml` without altering `phpmd.xml`):**
  - `string $requesterName = ''`, `string $requesterEmail = ''`, `string $subject = ''`, `string $body = ''` (paired with `validationAttributes()` mapping `requesterName => 'name'` and `requesterEmail => 'email'`).
- **`rules()`:**
  - `requesterName`: `['required', 'string', 'max:255']`
  - `requesterEmail`: `['required', 'string', 'email', 'max:255']`
  - `subject`: `['required', 'string', 'max:255']`
  - `body`: `['required', 'string', 'max:5000']`
- **Rate limiting (Agent call):**
  - Key: `'guest-ticket-submit:'.request()->ip()`, limit: **5 created tickets per 60 seconds**.
  - `submit(CreateGuestTicket $createGuestTicket)` checks `RateLimiter::tooManyAttempts($key, 5)` first (adding an error on `requesterEmail` with retry seconds and returning early if exceeded), validates `$this->validate()`, calls `RateLimiter::hit($key, 60)`, creates the ticket via `$createGuestTicket->execute(...)`, flashes `'created_tracking_token' => $ticket->tracking_token` to session, and redirects via `$this->redirect(URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]))`.
  - *Why hit after validation passes:* prevents automated ticket-creation floods while not penalizing a human visitor who made a validation typo.

#### `App\Livewire\Guest\TrackTicketLookupForm`

- **Public properties (`camelCase` for PHPMD `CamelCasePropertyName`):**
  - `string $requesterEmail = ''`, `string $trackingToken = ''` (with `validationAttributes()` mapping `requesterEmail => 'email'` and `trackingToken => 'tracking code'`).
- **`rules()`:**
  - `requesterEmail`: `['required', 'string', 'email', 'max:255']`
  - `trackingToken`: `['required', 'string', 'max:100']`
- **Rate limiting & lookup (Agent call):**
  - Key: `'guest-ticket-lookup:'.request()->ip()`, limit: **5 failed lookups per 60 seconds**.
  - Checks `RateLimiter::tooManyAttempts($key, 5)` before querying; if exceeded, adds throttle error on `trackingToken` and returns early.
  - Validates `$this->validate()`, normalizes `$email = Str::lower(trim($this->requesterEmail))` and `$token = trim($this->trackingToken)`.
  - Queries `Ticket::query()->where('tracking_token', $token)->whereRaw('LOWER(requester_email) = ?', [$email])->first()`.
  - On mismatch: `RateLimiter::hit($key, 60)` and `$this->addError('trackingToken', 'No ticket found matching that email address and tracking code.')`.
  - On match: `RateLimiter::clear($key)` and `$this->redirect(URL::signedRoute('tickets.track', ['trackingToken' => $ticket->tracking_token]))`.

### 5. Read-Only Tracking View (`GuestTicketTrackingController@show`)

- Queries `$ticket = Ticket::query()->where('tracking_token', $trackingToken)->firstOrFail()`.
- Queries public messages with explicit eager loading (safe under `Model::preventLazyLoading()`):
  ```php
  $messages = $ticket->messages()
      ->where('is_internal', false)
      ->with(['user', 'customer'])
      ->orderBy('created_at')
      ->orderBy('id')
      ->get();
  ```
- Renders `resources/views/guest/track-show.blade.php`:
  - If `session('created_tracking_token') === $ticket->tracking_token`, shows a prominent confirmation callout with the tracking code (`$ticket->tracking_token`) and a note to save the code or bookmark the signed page URL.
  - Displays ticket subject, readable status badge (`TicketStatus`), creation timestamp, requester name, and tracking code.
  - Lists `$messages` chronologically (author label: staff `$message->user->name` with a `Support` badge when `user_id` is set; `$message->customer->name` when `customer_id` is set; `$ticket->requester_name` otherwise). Internal notes (`is_internal = true`) are excluded at the SQL query level and never rendered.
  - Shows a read-only footer card inviting the visitor to log in (`route('login')`) or create a verified account (`route('register')`) — or visit `route('portal.home')` when already logged in as `customer` — to reply once customer portal replies land in Impl 5.

### 6. Canonical Plan Sync (`docs/plans/helpdesk.md`)

- Update stack references from "Livewire 3" to "Livewire 4" (matching Laravel 13 + Filament v5).
- Update § B.4 with the Impl 4 summary and plan link.
- Update § B.5 bullet on linking tickets to clarify the agreed security contract: linking a guest ticket to a customer account requires a logged-in verified `Customer` with matching email **and** possession of `tracking_token` (rotating `tracking_token` on claim).

### 7. What Is Left to the Builder / Implementation Plan

- Exact styling details and human-friendly status badge labels/colors on `TicketStatus` (e.g., a small `label(): string` helper method on `TicketStatus` if clean).
- Exact slice breakdown (recommended: **4a** install `livewire/livewire:^4.0` + `CreateGuestTicket` Action + tests → **4b** public layout + `SubmitTicketForm` on `/` + tests → **4c** signed `GuestTicketTrackingController` read-only thread view + tests → **4d** `TrackTicketLookupForm` at `/tickets/track` + `docs/plans/helpdesk.md` sync & full `make qa` / `make test`).
