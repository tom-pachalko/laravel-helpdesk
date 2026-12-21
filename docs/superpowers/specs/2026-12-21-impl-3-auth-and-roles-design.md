# Impl 3 — Auth and roles — design

Date: 2026-12-21  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.3  
Related: [`2026-12-18-impl-2-domain-model-design.md`](./2026-12-18-impl-2-domain-model-design.md), [`2026-12-18-laravel-mechanisms-map-design.md`](./2026-12-18-laravel-mechanisms-map-design.md)

## Intent and Why

Impl 2 introduced two strictly separated authenticatable models — `App\Models\Customer` (portal accounts) and `App\Models\User` (staff accounts with `Role::Agent` | `Role::Admin`) — along with company-scoped and company-less tickets, internal notes (`messages.is_internal`), and attachments. Today `config/auth.php` only defines the default `web` guard (`users`), no `Policies` exist, and customers have no way to register, log in, verify their email, or reset their password.

Impl 3 wires the dual-guard authentication layer, centralized authorization (`Policies` + a simple staff-management `Gate`), and complete customer portal authentication (including email verification and password reset) before guest/customer Livewire ticket portals (Impl 4–5) and the Filament staff panel (Impl 6) are built. Requiring email verification (`MustVerifyEmail`) for customers now directly protects Impl 5, where pre-existing guest tickets will be linkable to a customer account by email address.

## Goals, Non-Goals, and Anti-Goals

### Goals

- Configure dual session guards (`web` for staff `User`, `customer` for portal `Customer`), dual Eloquent user providers (`users`, `customers`), and dual password brokers (`users`, `customers` with a dedicated `customer_password_reset_tokens` table).
- Implement `MustVerifyEmail` on `Customer` and deliver complete customer auth HTTP flows: registration, login (with rate limiting), logout, password reset (`forgot-password` / `reset-password`), and email verification (`verify-email` notice, signed verification URL, throttled resend), plus a minimal protected `/portal` placeholder route (`auth:customer`, `verified`).
- Enforce domain authorization via Eloquent `Policies` (`TicketPolicy`, `MessagePolicy`, `AttachmentPolicy`) accepting `User|Customer` actors, plus a `manage-staff` `Gate` restricted to `Role::Admin`.
- Keep all policy checks safe under `Model::preventLazyLoading()` (active in `local` and `testing`).
- Cover guard isolation, policy matrix (admin, agent in/out of company, company-less tickets, verified/unverified customer, internal messages and internal-message attachments), and all customer auth HTTP flows with Pest Feature tests, keeping `make qa` green.

### Non-Goals

- **No Filament installation or `/admin/login` UI in Impl 3** (user decision: deferred to Impl 6 so Impl 3 stays lean and focused).
- **No Livewire 3 installation or ticket submission/listing UI** (deferred to Impl 4 and Impl 5).
- **No automatic linking of guest tickets to customer accounts on registration/verification** (deferred to Impl 5).
- **No 2FA or Socialite OAuth** (Phase 2).

### Anti-Goals (failures even if code runs)

- Cross-guard leakage: a logged-in `Customer` must never satisfy `auth:web`, and a logged-in `User` must never satisfy `auth:customer`.
- Changing `defaults.guard` away from `web`, which would introduce unnecessary friction when Filament mounts on `User` in Impl 6.
- Policies throwing `LazyLoadingViolationException` when relations (`companies`, `ticket`, `message`) were not preloaded by the caller.
- Allowing an unverified `Customer` into verified `/portal` routes or authorizing a `Customer` to view/download an internal `Message` (`is_internal = true`) or an `Attachment` belonging to an internal `Message`.

## Constraints

- **Framework & runtime:** Laravel 13 (`laravel/framework: ^13.17`) on PHP 8.5-fpm (custom Docker Compose), Tailwind CSS v4 + Vite already present, Mailpit configured for local SMTP, Pest 5 + Pint + Larastan (level 5) + PHPMD in `make qa`.
- **No git commands by the agent:** user owns all version control.
- **Small, testable slices with execution checkpoints:** pause after each slice during plan execution for user review/commit.
- **Repo language:** English in code, routes, UI copy, comments, and docs.

## Approaches Considered

### Approach 1 (Selected): "Breeze-lite" — Thin HTTP Controllers + Form Requests + Blade

Build focused `App\Http\Controllers\CustomerAuth\*` controllers, dedicated `FormRequest` classes (with `RateLimiter` on login), Blade auth views styled with existing Tailwind CSS v4, and explicit `Auth::guard('customer')` / `Password::broker('customers')` calls alongside the dual-guard config and Eloquent `Policies`.

- **Pros:** Zero friction with a non-default `customer` guard while keeping `web` default for future Filament; idiomatic showcase for classic HTTP + `FormRequest` validation per `laravel-mechanisms-map-design.md` (since Impl 4–5 use Livewire `rules()` and Impl 6 uses Filament forms); no extra Composer package surface; full control under Larastan level 5 and PHPMD.
- **Cons:** ~6 small controllers, Form Requests, and Blade templates authored directly in `app/` and `resources/views/`.

### Approach 2: `laravel/fortify` bound to the `customer` guard + Blade views

Install `laravel/fortify` (`^1.45`), point `config/fortify.php` at `guard => 'customer'` and `passwords => 'customers'`, and wire Blade views + Fortify Actions.

- **Pros:** First-party headless auth routes and throttling handled inside the package.
- **Cons:** Awkward middleware overrides when `defaults.guard` remains `web` while Fortify targets `customer`; Phase 2 2FA targets staff in Filament (which has native MFA) rather than customers, so Fortify adds little long-term leverage here; generated Action stubs often require cleanup for PHPMD/Larastan.

### Approach 3: Install `livewire/livewire` early and build Customer Auth in Livewire

Pull Livewire 3 installation forward from Impl 4 into Impl 3 and implement login/register/password-reset screens as Livewire components (plus signed GET controller for email verification and POST logout).

- **Pros:** Uniform Livewire component style across customer auth and Impl 4–5 portal screens.
- **Cons:** Blurs the scope boundary between Impl 3 (Auth & roles) and Impl 4 (Portal UI), and gives up the cleanest natural place in MVP for classic HTTP `FormRequest` validation.

**Decision:** User selected **Approach 1** (together with deferring Filament installation to Impl 6 and including full customer auth flows: register, login, logout, password reset, and `MustVerifyEmail`).

---

## Detailed Design

### 1. User-Decided Decisions

1. **Filament timing (Option A):** Do not install Filament in Impl 3. Configure and test the `web` guard (`User`) and staff authorization via `Policies` / `Gate` in Pest (`actingAs($staff, 'web')`); Filament UI lands in Impl 6.
2. **Customer auth scope (Variant 1):** Implement registration, login, logout, password reset (`customer_password_reset_tokens` → Mailpit), and email verification (`MustVerifyEmail` → Mailpit).
3. **Implementation style (Approach 1):** Breeze-lite thin HTTP controllers + `FormRequest` classes + Blade views on Tailwind CSS v4, with no new auth packages.

### 2. Authentication Guards, Providers, and Brokers (`config/auth.php`)

- **Defaults:** Keep `'guard' => env('AUTH_GUARD', 'web')` and `'passwords' => env('AUTH_PASSWORD_BROKER', 'users')` unchanged so staff / future Filament works on standard Laravel defaults.
- **Guards:**
  - `web`: `driver => 'session'`, `provider => 'users'`
  - `customer`: `driver => 'session'`, `provider => 'customers'`
- **Providers:**
  - `users`: `driver => 'eloquent'`, `model => App\Models\User::class`
  - `customers`: `driver => 'eloquent'`, `model => App\Models\Customer::class`
- **Password brokers:**
  - `users`: `provider => 'users'`, `table => 'password_reset_tokens'`, `expire => 60`, `throttle => 60`
  - `customers`: `provider => 'customers'`, `table => 'customer_password_reset_tokens'`, `expire => 60`, `throttle => 60`
- **Migration:** Create `customer_password_reset_tokens` (`email` string primary, `token` string, `created_at` timestamp nullable) so staff and customer accounts never collide on password reset tokens even if an email exists in both tables.
- **`Customer` model:** Implement `Illuminate\Contracts\Auth\MustVerifyEmail` on `App\Models\Customer` (`CustomerFactory` already sets `email_verified_at => now()` by default and provides `unverified()`, so existing Impl 2 tests and `DatabaseSeeder` remain valid).

### 3. Customer Routes, Middleware, and Notifications

*(Agent calls noted below where not explicitly specified by the user.)*

- **URL layout & route names (Agent call):** Place customer auth routes at standard root paths (`/login`, `/register`, `/logout`, `/forgot-password`, `/reset-password/{token}`, `/verify-email`, `/verify-email/{id}/{hash}`, `/email/verification-notification`) using standard Laravel route names (`login`, `register`, `logout`, `password.request`, `password.email`, `password.reset`, `password.store`, `verification.notice`, `verification.verify`, `verification.send`), and place the authenticated customer landing placeholder at `GET /portal` (`portal.home`).
  - *Why:* Filament in Impl 6 mounts all staff auth routes under `/admin/*` (`filament.admin.auth.login`), so root auth paths have zero collision and allow Laravel's built-in `VerifyEmail`, `ResetPassword`, and `EnsureEmailIsVerified` (`verified` middleware) to resolve standard route names out of the box.
- **Route middleware groups:**
  - Guest customer routes (`register`, `login`, `forgot-password`, `reset-password`): `middleware('guest:customer')`.
  - Authenticated-but-possibly-unverified customer routes:
    - `GET /verify-email` (`verification.notice`): `middleware('auth:customer')`
    - `GET /verify-email/{id}/{hash}` (`verification.verify`): `middleware(['auth:customer', 'signed', 'throttle:6,1'])`
    - `POST /email/verification-notification` (`verification.send`): `middleware(['auth:customer', 'throttle:6,1'])`
    - `POST /logout` (`logout`): `middleware('auth:customer')`
  - Verified customer portal area:
    - `GET /portal` (`portal.home`): `middleware(['auth:customer', 'verified'])` — renders a simple placeholder page showing the signed-in customer's name/email and a logout button (to be replaced by the Livewire customer ticket list in Impl 5).
- **Middleware redirects (`bootstrap/app.php`, Agent call):**
  - `$middleware->redirectGuestsTo(fn (Request $request): string => route('login'));`
  - `$middleware->redirectUsersTo(fn (Request $request): string => route('portal.home'));`
  - *(Note: when `auth:customer` runs, Laravel calls `Auth::shouldUse('customer')` for that request, so `$request->user()`, `EmailVerificationRequest`, `EnsureEmailIsVerified`, and `Gate` automatically resolve the `Customer` instance. In Impl 6, Filament registers its own panel-level `Authenticate` middleware redirecting `/admin/*` guests to `/admin/login`.)*
- **Session handling & login throttling (Agent call):**
  - Login `FormRequest` (`LoginCustomerRequest`) throttles failed attempts via `RateLimiter` keyed on `Str::transliterate(Str::lower($email)).'|'.$ip` (5 attempts per minute, firing `Illuminate\Auth\Events\Lockout` and returning a validation error on `email`).
  - Successful login calls `$request->session()->regenerate()`.
  - Customer logout calls `Auth::guard('customer')->logout()`, `$request->session()->invalidate()`, and `$request->session()->regenerateToken()`.
- **Auth notifications delivery (Agent call):**
  - Registration dispatches `Illuminate\Auth\Events\Registered($customer)`, triggering Laravel's built-in `SendEmailVerificationNotification` listener synchronously over the configured mailer (`smtp` → Mailpit locally; faked in tests).
  - Password reset uses `Password::broker('customers')` sending Laravel's standard `ResetPassword` notification on `Customer` synchronously over the configured mailer. Domain queued notifications (`ShouldQueue` on Redis) remain scoped to Impl 7 as planned in `helpdesk.md`.

### 4. Authorization: Policies and Gates

All policy methods accept `User|Customer $actor` as their first parameter so authorization works uniformly regardless of whether `web` or `customer` is the active guard (or when called via `$actor->can(...)` / `Gate::forUser($actor)`).

#### Lazy-loading safety rule

`Model::preventLazyLoading(! $this->app->isProduction())` is active. Policies **must not** trigger implicit magic-property lazy loads:

- **Agent company membership check:** If `$staff->relationLoaded('companies')`, check `$staff->companies->contains('id', $ticket->company_id)`; otherwise query `$staff->companies()->whereKey($ticket->company_id)->exists()`.
- **Child-to-parent checks (`Message`, `Attachment`):** Use `$message->loadMissing('ticket')` and `$attachment->loadMissing(['ticket', 'message'])` before inspecting parent models (`loadMissing` is an explicit eager-load call and does not violate `preventLazyLoading`).

#### `TicketPolicy` (`app/Policies/TicketPolicy.php`)

| Ability | `User` (`Role::Admin`) | `User` (`Role::Agent`) | `Customer` |
|---------|------------------------|------------------------|------------|
| `viewAny` | `true` | `true` | `$actor->hasVerifiedEmail()` |
| `view(Ticket)` | `true` | `$ticket->company_id === null` OR agent belongs to `$ticket->company_id` | `$actor->hasVerifiedEmail()` AND `$ticket->customer_id !== null && $ticket->customer_id === $actor->id` |
| `create` | `true` | `true` | `$actor->hasVerifiedEmail()` *(anonymous guest creation in Impl 4 is public, outside `Gate`)* |
| `reply(Ticket)` | `true` | Same as `view` | Same as `view` |
| `addInternalNote(Ticket)` | `true` | Same as `view` | `false` |
| `transitionStatus(Ticket)` | `true` | Same as `view` | `false` *(Agent call: staff-only in Impl 3; if Impl 5 adds customer reopen, it can extend or add an explicit ability)* |
| `assign(Ticket)` | `true` | Same as `view` | `false` |
| `updatePriority(Ticket)` | `true` | Same as `view` | `false` |

#### `MessagePolicy` (`app/Policies/MessagePolicy.php`)

- `view(User|Customer $actor, Message $message): bool`:
  1. Load missing `ticket`; if `! $TicketPolicy->view($actor, $message->ticket)` → `false`.
  2. If `$actor instanceof Customer` and `$message->is_internal` → `false`.
  3. Otherwise `true`.

#### `AttachmentPolicy` (`app/Policies/AttachmentPolicy.php`)

- `view(User|Customer $actor, Attachment $attachment): bool` and `download(User|Customer $actor, Attachment $attachment): bool` (delegates to `view`):
  1. Load missing `['ticket', 'message']`; if `! $TicketPolicy->view($actor, $attachment->ticket)` → `false`.
  2. If `$actor instanceof Customer` and `$attachment->message?->is_internal === true` → `false`.
  3. Otherwise `true`.
  - *(Note: guest token-based attachment access on the public tracking page in Impl 4/7 will authorize via tracking token rather than authenticated `Gate`.)*

#### Staff administration Gate (`AppServiceProvider::boot()`)

- `Gate::define('manage-staff', fn (User|Customer $actor): bool => $actor instanceof User && $actor->role === Role::Admin);`
- Used in Impl 6 to restrict agent/company management in Filament to admins, matching `laravel-mechanisms-map-design.md` ("Gates only for simple flags").

### 5. What Is Left to the Builder / Implementation Plan

- Exact folder/class naming under `app/Http/Controllers/CustomerAuth/` and `app/Http/Requests/CustomerAuth/`.
- Visual polish of the Tailwind v4 Blade auth layout (`resources/views/layouts/guest.blade.php` or Blade component `<x-guest-layout>`) and form partials — keep clean, accessible, minimal English copy, using `@vite(['resources/css/app.css', 'resources/js/app.js'])`.
- Splitting execution into small, reviewable slices (recommended: **3a** dual guards & password broker + tests → **3b** Policies & `manage-staff` Gate + tests → **3c** register/login/logout + `/portal` placeholder + tests → **3d** email verification + password reset + tests → **3e** `docs/plans/helpdesk.md` sync & full `make qa` / `make test` verification).
