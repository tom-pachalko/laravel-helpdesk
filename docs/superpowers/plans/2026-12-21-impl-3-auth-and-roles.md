# Impl 3 — Auth and Roles Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Wire dual session guards (`web` for staff `User`, `customer` for portal `Customer`), lazy-loading-safe Eloquent `Policies` + `manage-staff` `Gate`, and Breeze-lite customer authentication (login, registration, logout, `MustVerifyEmail`, and password reset) across testable slices 3a–3e.

**Architecture:** Keep `web` (`users`) as Laravel's default guard for future Filament (Impl 6) while isolating portal customers onto a dedicated `customer` session guard and `customers` password broker (`customer_password_reset_tokens`). Authorize domain models through `TicketPolicy`, `MessagePolicy`, and `AttachmentPolicy` typed for `User|Customer` actors without triggering implicit lazy loads, and implement customer auth via thin HTTP controllers, `FormRequest` validation, and Vite-safe Tailwind v4 Blade views.

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Blade + Tailwind CSS v4, Pest 5, Laravel Pint, Larastan (level 5), PHPMD (`make qa`, `make test`).

**Spec:** [`docs/superpowers/specs/2026-12-21-impl-3-auth-and-roles-design.md`](../specs/2026-12-21-impl-3-auth-and-roles-design.md)

## Global Constraints

- Framework & runtime: Laravel 13 (`laravel/framework: ^13.17`) on PHP 8.5-fpm via `make` wrappers (`make test`, `make qa`, `make artisan cmd="..."`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Pause after each slice/task, summarize changes and verification output, and wait for explicit user OK before starting the next slice.
- Do not install Filament (deferred to Impl 6) or Livewire 3 (deferred to Impl 4) or any external auth package in Impl 3.
- Keep `defaults.guard` as `'web'` and `defaults.passwords` as `'users'` in `config/auth.php`.
- `Model::preventLazyLoading(! $this->app->isProduction())` remains enabled; no policy or controller may trigger `LazyLoadingViolationException`.
- CI (`.github/workflows/ci.yml`) runs Pest without `npm run build`; all Blade layouts must guard `@vite(...)` with `file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))`.
- Repo surface (code, routes, UI copy, comments, docs) is English.
- `make qa` (`pint --test` + `phpstan` level 5 + `phpmd`) and `make test` must pass cleanly without silencing rules.

## Review Focus

1. **Cross-identity email collision (`same@example.com` exists in both `users` and `customers`):** Customer login and password reset must authenticate and write reset tokens exclusively against `customers` / `customer_password_reset_tokens`, leaving `users` and `password_reset_tokens` untouched (pinned in Task 1 & Task 5).
2. **Policy checks on freshly queried models with unloaded relations under `preventLazyLoading`:** Calling `$agent->can('view', $ticket)` (with `companies` unloaded) and `$customer->can('download', $attachment)` (with `ticket` and `message` unloaded) must return the expected boolean without throwing `LazyLoadingViolationException` (pinned in Task 2).
3. **Case-insensitive login throttling and lockout recovery:** Five failed customer login attempts using mixed-case variants of the same email from one IP must lock out the 6th attempt with an `email` validation error and dispatch `Lockout` (pinned in Task 3).
4. **Cross-customer or tampered signed email verification URL:** An authenticated unverified Customer B visiting a valid signed verification link generated for Customer A must receive `403` and remain unverified (pinned in Task 4).
5. **Rendering auth/portal Blade views without a built Vite manifest (CI environment):** `GET /login` and `GET /portal` must return HTTP `200` even when neither `public/build/manifest.json` nor `public/hot` exists (pinned in Task 3).

## File Map

| Path | Responsibility |
|------|----------------|
| `config/auth.php` | `web` + `customer` guards, `users` + `customers` providers, `users` + `customers` password brokers |
| `database/migrations/2026_12_21_120000_create_customer_password_reset_tokens_table.php` | Dedicated `customer_password_reset_tokens` table |
| `app/Models/Customer.php` | Add `MustVerifyEmail` contract implementation |
| `app/Policies/TicketPolicy.php` | Ticket ACL for `User\|Customer` (`viewAny`, `view`, `create`, `reply`, `addInternalNote`, `transitionStatus`, `assign`, `updatePriority`) |
| `app/Policies/MessagePolicy.php` | Message `view` ACL hiding `is_internal` from `Customer` |
| `app/Policies/AttachmentPolicy.php` | Attachment `view` / `download` ACL hiding internal-message attachments from `Customer` |
| `app/Providers/AppServiceProvider.php` | Register `manage-staff` `Gate` (`Role::Admin` only) |
| `bootstrap/app.php` | Configure `redirectGuestsTo` (`login`) and `redirectUsersTo` (`portal.home`) |
| `routes/customer_auth.php` | Customer guest/auth routes + `/portal` placeholder route (included from `routes/web.php`) |
| `routes/web.php` | Require `routes/customer_auth.php` |
| `app/Http/Requests/CustomerAuth/LoginCustomerRequest.php` | Customer login validation, `Auth::guard('customer')->attempt()`, and `RateLimiter` lockout |
| `app/Http/Requests/CustomerAuth/RegisterCustomerRequest.php` | Customer registration validation (unique `customers.email`, confirmed password) |
| `app/Http/Requests/CustomerAuth/ForgotPasswordCustomerRequest.php` | Customer password-reset link email validation |
| `app/Http/Requests/CustomerAuth/ResetPasswordCustomerRequest.php` | Customer password-reset token + confirmed password validation |
| `app/Http/Controllers/CustomerAuth/AuthenticatedSessionController.php` | Customer `create` (login view), `store` (authenticate + regenerate), `destroy` (logout + invalidate) |
| `app/Http/Controllers/CustomerAuth/RegisteredCustomerController.php` | Customer `create` (register view) and `store` (create unverified customer, fire `Registered`, login) |
| `app/Http/Controllers/CustomerAuth/EmailVerificationController.php` | Customer `notice`, `verify` (`EmailVerificationRequest`), and `resend` |
| `app/Http/Controllers/CustomerAuth/PasswordResetLinkController.php` | Customer `create` (forgot form) and `store` (`Password::broker('customers')->sendResetLink`) |
| `app/Http/Controllers/CustomerAuth/NewPasswordController.php` | Customer `create` (reset form) and `store` (`Password::broker('customers')->reset`) |
| `resources/views/layouts/customer-auth.blade.php` | Minimal Tailwind v4 layout with CI-safe `@vite` check |
| `resources/views/customer-auth/login.blade.php` | Customer login form |
| `resources/views/customer-auth/register.blade.php` | Customer registration form |
| `resources/views/customer-auth/verify-email.blade.php` | Email verification prompt + resend + logout |
| `resources/views/customer-auth/forgot-password.blade.php` | Forgot password form |
| `resources/views/customer-auth/reset-password.blade.php` | Reset password form |
| `resources/views/portal/home.blade.php` | Authenticated & verified `/portal` placeholder with logout button |
| `resources/views/welcome.blade.php` | Fix top nav `@auth('customer')` → `route('portal.home')` |
| `tests/Feature/Auth/DualGuardConfigTest.php` | Slice 3a guard/provider/broker isolation tests |
| `tests/Feature/Auth/AuthorizationPoliciesTest.php` | Slice 3b policy & gate matrix + lazy-loading safety tests |
| `tests/Feature/Auth/CustomerAuthenticationTest.php` | Slice 3c login, throttling, logout, redirects, CI-safe Vite render tests |
| `tests/Feature/Auth/CustomerRegistrationAndVerificationTest.php` | Slice 3d registration + `MustVerifyEmail` flow tests |
| `tests/Feature/Auth/CustomerPasswordResetTest.php` | Slice 3e password reset flow & cross-table isolation tests |
| `docs/plans/helpdesk.md` | Sync § B.3 completion details |

---

### Task 1: Slice 3a — Dual guards, customer password broker, and `MustVerifyEmail`

**Files:**
- Modify: `config/auth.php`
- Create: `database/migrations/2026_12_21_120000_create_customer_password_reset_tokens_table.php`
- Modify: `app/Models/Customer.php`
- Test: `tests/Feature/Auth/DualGuardConfigTest.php`

**Interfaces:**
- Consumes: `App\Models\User`, `App\Models\Customer`
- Produces:
  - Session guard `'customer'` backed by Eloquent provider `'customers'` (`App\Models\Customer::class`)
  - Password broker `'customers'` backed by provider `'customers'` and table `'customer_password_reset_tokens'` (`expire: 60`, `throttle: 60`)
  - `App\Models\Customer implements Illuminate\Contracts\Auth\MustVerifyEmail`

- [x] **Step 1: Write the failing test in `tests/Feature/Auth/DualGuardConfigTest.php`**

```php
<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

it('keeps web as the default guard and isolates web and customer guards', function () {
    $staff = User::factory()->agent()->create();
    $customer = Customer::factory()->create();

    expect(config('auth.defaults.guard'))->toBe('web')
        ->and(config('auth.defaults.passwords'))->toBe('users');

    Auth::guard('customer')->login($customer);

    expect(Auth::guard('customer')->check())->toBeTrue()
        ->and(Auth::guard('customer')->id())->toBe($customer->id)
        ->and(Auth::guard('web')->check())->toBeFalse();

    Auth::guard('customer')->logout();
    Auth::guard('web')->login($staff);

    expect(Auth::guard('web')->check())->toBeTrue()
        ->and(Auth::guard('customer')->check())->toBeFalse();
});

it('implements MustVerifyEmail on Customer', function () {
    $customer = Customer::factory()->unverified()->create();

    expect($customer)->toBeInstanceOf(MustVerifyEmail::class)
        ->and($customer->hasVerifiedEmail())->toBeFalse();
});

it('stores customer reset tokens in customer_password_reset_tokens even when a staff user shares the email', function () {
    User::factory()->agent()->create(['email' => 'shared@example.com']);
    $customer = Customer::factory()->create(['email' => 'shared@example.com']);

    $token = Password::broker('customers')->createToken($customer);

    expect($token)->not->toBeEmpty()
        ->and(DB::table('customer_password_reset_tokens')->where('email', 'shared@example.com')->count())->toBe(1)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
});
```

- [x] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=DualGuardConfigTest"`  
Expected: FAIL (`Auth guard [customer] is not defined` / missing interface & table).

- [x] **Step 3: Add `customer_password_reset_tokens` migration, update `config/auth.php`, and implement `MustVerifyEmail` on `Customer`**

- In `database/migrations/2026_12_21_120000_create_customer_password_reset_tokens_table.php`, create `customer_password_reset_tokens` with `$table->string('email')->primary()`, `$table->string('token')`, `$table->timestamp('created_at')->nullable()`.
- In `config/auth.php`, add `'customer' => ['driver' => 'session', 'provider' => 'customers']` to `guards`, `'customers' => ['driver' => 'eloquent', 'model' => Customer::class]` to `providers`, and `'customers' => ['provider' => 'customers', 'table' => 'customer_password_reset_tokens', 'expire' => 60, 'throttle' => 60]` to `passwords`.
- In `app/Models/Customer.php`, add `implements MustVerifyEmail` (`Illuminate\Contracts\Auth\MustVerifyEmail`).

- [x] **Step 4: Run migration, test, and QA**

Run: `make artisan cmd="migrate" && make artisan cmd="test --filter=DualGuardConfigTest" && make qa`  
Expected: PASS (3 tests passing, Pint/PHPStan/PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 3a changes and verification output. Wait for user OK before Task 2.

---

### Task 2: Slice 3b — Domain `Policies` and `manage-staff` `Gate`

**Files:**
- Create: `app/Policies/TicketPolicy.php`
- Create: `app/Policies/MessagePolicy.php`
- Create: `app/Policies/AttachmentPolicy.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Test: `tests/Feature/Auth/AuthorizationPoliciesTest.php`

**Interfaces:**
- Consumes: `App\Models\User`, `App\Models\Customer`, `App\Models\Ticket`, `App\Models\Message`, `App\Models\Attachment`, `App\Enums\Role`
- Produces:
  - `TicketPolicy`:
    - `viewAny(User|Customer $actor): bool`
    - `view(User|Customer $actor, Ticket $ticket): bool`
    - `create(User|Customer $actor): bool`
    - `reply(User|Customer $actor, Ticket $ticket): bool`
    - `addInternalNote(User|Customer $actor, Ticket $ticket): bool`
    - `transitionStatus(User|Customer $actor, Ticket $ticket): bool`
    - `assign(User|Customer $actor, Ticket $ticket): bool`
    - `updatePriority(User|Customer $actor, Ticket $ticket): bool`
  - `MessagePolicy`:
    - `view(User|Customer $actor, Message $message): bool`
  - `AttachmentPolicy`:
    - `view(User|Customer $actor, Attachment $attachment): bool`
    - `download(User|Customer $actor, Attachment $attachment): bool`
  - Gate `'manage-staff'` (`User|Customer $actor => bool`, true only for `User` with `Role::Admin`)

- [ ] **Step 1: Write the failing test in `tests/Feature/Auth/AuthorizationPoliciesTest.php`**

```php
<?php

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('allows admin full ticket, internal note, attachment, and manage-staff access', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->create();
    $ticket = Ticket::factory()->create(['company_id' => $company->id]);
    $internal = Message::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $admin->id, 'is_internal' => true]);
    $attachment = Attachment::factory()->create(['ticket_id' => $ticket->id, 'message_id' => $internal->id]);

    expect($admin->can('viewAny', Ticket::class))->toBeTrue()
        ->and($admin->can('view', $ticket))->toBeTrue()
        ->and($admin->can('addInternalNote', $ticket))->toBeTrue()
        ->and($admin->can('transitionStatus', $ticket))->toBeTrue()
        ->and($admin->can('assign', $ticket))->toBeTrue()
        ->and($admin->can('updatePriority', $ticket))->toBeTrue()
        ->and($admin->can('view', $internal))->toBeTrue()
        ->and($admin->can('download', $attachment))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('manage-staff'))->toBeTrue();
});

it('scopes agent access to assigned companies and company-less tickets and denies manage-staff', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $agent->companies()->attach($companyA);

    $ownCompanyTicket = Ticket::factory()->create(['company_id' => $companyA->id]);
    $otherCompanyTicket = Ticket::factory()->create(['company_id' => $companyB->id]);
    $generalTicket = Ticket::factory()->companyLess()->create();

    $freshAgent = User::query()->findOrFail($agent->id);

    expect($freshAgent->can('view', $ownCompanyTicket))->toBeTrue()
        ->and($freshAgent->can('transitionStatus', $ownCompanyTicket))->toBeTrue()
        ->and($freshAgent->can('view', $generalTicket))->toBeTrue()
        ->and($freshAgent->can('addInternalNote', $generalTicket))->toBeTrue()
        ->and($freshAgent->can('view', $otherCompanyTicket))->toBeFalse()
        ->and($freshAgent->can('reply', $otherCompanyTicket))->toBeFalse()
        ->and($freshAgent->can('transitionStatus', $otherCompanyTicket))->toBeFalse()
        ->and(Gate::forUser($freshAgent)->allows('manage-staff'))->toBeFalse();
});

it('restricts verified customer to own tickets, hides internal messages/attachments, and blocks staff actions', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $unverified = Customer::factory()->unverified()->create();

    $ownTicket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $otherTicket = Ticket::factory()->create(['customer_id' => $otherCustomer->id]);
    $guestTicket = Ticket::factory()->create(['customer_id' => null]);
    $unverifiedTicket = Ticket::factory()->create(['customer_id' => $unverified->id]);

    $publicMsg = Message::factory()->create(['ticket_id' => $ownTicket->id, 'is_internal' => false]);
    $internalMsg = Message::factory()->create(['ticket_id' => $ownTicket->id, 'is_internal' => true]);

    $ticketLevelAttachment = Attachment::factory()->create(['ticket_id' => $ownTicket->id, 'message_id' => null]);
    $publicAttachment = Attachment::factory()->create(['ticket_id' => $ownTicket->id, 'message_id' => $publicMsg->id]);
    $internalAttachment = Attachment::factory()->create(['ticket_id' => $ownTicket->id, 'message_id' => $internalMsg->id]);

    $freshTicketAttachment = Attachment::query()->findOrFail($ticketLevelAttachment->id);
    $freshPublicAttachment = Attachment::query()->findOrFail($publicAttachment->id);
    $freshInternalAttachment = Attachment::query()->findOrFail($internalAttachment->id);

    expect($customer->can('viewAny', Ticket::class))->toBeTrue()
        ->and($customer->can('create', Ticket::class))->toBeTrue()
        ->and($customer->can('view', $ownTicket))->toBeTrue()
        ->and($customer->can('reply', $ownTicket))->toBeTrue()
        ->and($customer->can('addInternalNote', $ownTicket))->toBeFalse()
        ->and($customer->can('transitionStatus', $ownTicket))->toBeFalse()
        ->and($customer->can('assign', $ownTicket))->toBeFalse()
        ->and($customer->can('updatePriority', $ownTicket))->toBeFalse()
        ->and($customer->can('view', $otherTicket))->toBeFalse()
        ->and($customer->can('view', $guestTicket))->toBeFalse()
        ->and($customer->can('view', $publicMsg))->toBeTrue()
        ->and($customer->can('view', $internalMsg))->toBeFalse()
        ->and($customer->can('download', $freshTicketAttachment))->toBeTrue()
        ->and($customer->can('download', $freshPublicAttachment))->toBeTrue()
        ->and($customer->can('download', $freshInternalAttachment))->toBeFalse()
        ->and($unverified->can('viewAny', Ticket::class))->toBeFalse()
        ->and($unverified->can('create', Ticket::class))->toBeFalse()
        ->and($unverified->can('view', $unverifiedTicket))->toBeFalse()
        ->and(Gate::forUser($customer)->allows('manage-staff'))->toBeFalse();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=AuthorizationPoliciesTest"`  
Expected: FAIL (Policies and `manage-staff` Gate do not exist yet, so `$admin->can(...)` returns `false`).

- [ ] **Step 3: Implement `TicketPolicy`, `MessagePolicy`, `AttachmentPolicy`, and `manage-staff` Gate**

- In `app/Policies/TicketPolicy.php`: implement the exact table from Spec § 4. For `Role::Agent` company checks, use `$actor->relationLoaded('companies') ? $actor->companies->contains('id', $ticket->company_id) : $actor->companies()->whereKey($ticket->company_id)->exists()`.
- In `app/Policies/MessagePolicy.php`: inject `TicketPolicy`, call `$message->loadMissing('ticket')`, require `$this->ticketPolicy->view($actor, $message->ticket)`, and reject `$actor instanceof Customer && $message->is_internal`.
- In `app/Policies/AttachmentPolicy.php`: inject `TicketPolicy`, call `$attachment->loadMissing(['ticket', 'message'])`, require `$this->ticketPolicy->view($actor, $attachment->ticket)`, reject `$actor instanceof Customer && $attachment->message?->is_internal === true`, and have `download()` delegate to `view()`.
- In `app/Providers/AppServiceProvider.php` `boot()`: register `Gate::define('manage-staff', fn (User|Customer $actor): bool => $actor instanceof User && $actor->role === Role::Admin);`.

- [ ] **Step 4: Run tests and QA**

Run: `make artisan cmd="test --filter=AuthorizationPoliciesTest" && make qa`  
Expected: PASS (all policy/gate assertions pass without `LazyLoadingViolationException`; Pint/PHPStan/PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 3b changes and verification output. Wait for user OK before Task 3.

---

### Task 3: Slice 3c — Customer session auth (login, lockout, logout), redirects, and `/portal` placeholder

**Files:**
- Modify: `bootstrap/app.php`
- Create: `app/Http/Requests/CustomerAuth/LoginCustomerRequest.php`
- Create: `app/Http/Controllers/CustomerAuth/AuthenticatedSessionController.php`
- Create: `resources/views/layouts/customer-auth.blade.php`
- Create: `resources/views/customer-auth/login.blade.php`
- Create: `resources/views/portal/home.blade.php`
- Modify: `resources/views/welcome.blade.php`
- Create: `routes/customer_auth.php`
- Modify: `routes/web.php`
- Test: `tests/Feature/Auth/CustomerAuthenticationTest.php`

**Interfaces:**
- Consumes: `'customer'` guard from Task 1
- Produces:
  - `GET /login` (`login`), `POST /login` (`guest:customer`)
  - `POST /logout` (`logout`, `auth:customer`)
  - `GET /portal` (`portal.home`, `auth:customer` — tightened to `['auth:customer', 'verified']` in Task 4 once `verification.notice` exists)
  - `LoginCustomerRequest::authenticate(): void` (5 attempts / 60s `RateLimiter` keyed on `Str::transliterate(Str::lower($email)).'|'.$ip`, fires `Illuminate\Auth\Events\Lockout`)
  - Layout `layouts.customer-auth` with CI-safe `@vite` guard

- [ ] **Step 1: Write the failing test in `tests/Feature/Auth/CustomerAuthenticationTest.php`**

```php
<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;

it('renders login page without requiring a built Vite manifest and redirects guests from /portal', function () {
    $this->get('/login')->assertOk()->assertSee('Log in');
    $this->get('/portal')->assertRedirect(route('login'));
});

it('authenticates a customer on the customer guard without authenticating web and logs out cleanly', function () {
    User::factory()->agent()->create(['email' => 'portal@example.com', 'password' => 'staff-secret']);
    $customer = Customer::factory()->create(['email' => 'portal@example.com', 'password' => 'customer-secret']);

    $this->post('/login', [
        'email' => 'portal@example.com',
        'password' => 'customer-secret',
    ])->assertRedirect(route('portal.home'));

    $this->assertAuthenticatedAs($customer, 'customer');
    $this->assertGuest('web');

    $this->get('/login')->assertRedirect(route('portal.home'));
    $this->get('/portal')->assertOk()->assertSee($customer->email);

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest('customer');
});

it('rejects invalid credentials and throttles after five failed attempts case-insensitively', function () {
    Event::fake([Lockout::class]);
    Customer::factory()->create(['email' => 'locked@example.com', 'password' => 'correct-password']);

    foreach (range(1, 5) as $attempt) {
        $email = $attempt % 2 === 0 ? 'LOCKED@example.com' : 'locked@example.com';

        $this->post('/login', [
            'email' => $email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post('/login', [
        'email' => 'Locked@Example.com',
        'password' => 'correct-password',
    ])->assertSessionHasErrors('email');

    Event::assertDispatched(Lockout::class);
    $this->assertGuest('customer');
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CustomerAuthenticationTest"`  
Expected: FAIL (`404` on `/login` and `/portal`).

- [ ] **Step 3: Implement login request, session controller, redirects, Blade views, and routes**

- In `bootstrap/app.php` `withMiddleware`: configure `$middleware->redirectGuestsTo(fn (): string => route('login'))` and `$middleware->redirectUsersTo(fn (): string => route('portal.home'))`.
- In `app/Http/Requests/CustomerAuth/LoginCustomerRequest.php`: normalize `email` to lowercase in `prepareForValidation()`, validate `email` (`required|string|email`) and `password` (`required|string`); implement `authenticate(): void` calling `ensureIsNotRateLimited()`, `Auth::guard('customer')->attempt($this->only('email', 'password'), $this->boolean('remember'))`, `RateLimiter::hit($this->throttleKey())` on failure with `ValidationException::withMessages(['email' => trans('auth.failed')])`, and `RateLimiter::clear($this->throttleKey())` on success.
- In `app/Http/Controllers/CustomerAuth/AuthenticatedSessionController.php`: `create(): View`, `store(LoginCustomerRequest $request): RedirectResponse` (`$request->authenticate()`, `$request->session()->regenerate()`, `redirect()->intended(route('portal.home', absolute: false))`), `destroy(Request $request): RedirectResponse` (`Auth::guard('customer')->logout()`, `$request->session()->invalidate()`, `$request->session()->regenerateToken()`, `redirect('/')`).
- Create `resources/views/layouts/customer-auth.blade.php` (using `@if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot'))) @vite(['resources/css/app.css', 'resources/js/app.js']) @endif`), `resources/views/customer-auth/login.blade.php`, and `resources/views/portal/home.blade.php`.
- In `resources/views/welcome.blade.php`: change `@auth` to `@auth('customer')` and `url('/dashboard')` to `route('portal.home')` (`Customer Portal`).
- Wire `routes/customer_auth.php` and require it from `routes/web.php`.

- [ ] **Step 4: Run tests and QA**

Run: `make artisan cmd="test --filter=CustomerAuthenticationTest" && make qa`  
Expected: PASS (3 tests passing, Pint/PHPStan/PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 3c changes and verification output. Wait for user OK before Task 4.

---

### Task 4: Slice 3d — Customer registration and email verification (`MustVerifyEmail`)

**Files:**
- Create: `app/Http/Requests/CustomerAuth/RegisterCustomerRequest.php`
- Create: `app/Http/Controllers/CustomerAuth/RegisteredCustomerController.php`
- Create: `app/Http/Controllers/CustomerAuth/EmailVerificationController.php`
- Create: `resources/views/customer-auth/register.blade.php`
- Create: `resources/views/customer-auth/verify-email.blade.php`
- Modify: `routes/customer_auth.php`
- Test: `tests/Feature/Auth/CustomerRegistrationAndVerificationTest.php`

**Interfaces:**
- Consumes: `Customer implements MustVerifyEmail` (Task 1), `layouts.customer-auth` & `portal.home` (Task 3)
- Produces:
  - `GET /register` (`register`), `POST /register` (`guest:customer`)
  - `GET /verify-email` (`verification.notice`, `auth:customer`)
  - `GET /verify-email/{id}/{hash}` (`verification.verify`, `['auth:customer', 'signed', 'throttle:6,1']`)
  - `POST /email/verification-notification` (`verification.send`, `['auth:customer', 'throttle:6,1']`)
  - `/portal` (`portal.home`) updated to middleware `['auth:customer', 'verified']`

- [ ] **Step 1: Write the failing test in `tests/Feature/Auth/CustomerRegistrationAndVerificationTest.php`**

```php
<?php

use App\Models\Customer;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

it('registers an unverified customer, sends VerifyEmail notification, and gates /portal behind verification', function () {
    Notification::fake();

    $this->get('/register')->assertOk();

    $this->post('/register', [
        'name' => 'Jane Doe',
        'email' => 'JANE@Example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect(route('verification.notice'));

    $customer = Customer::query()->where('email', 'jane@example.com')->firstOrFail();

    $this->assertAuthenticatedAs($customer, 'customer');
    expect($customer->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($customer, VerifyEmail::class);

    $this->get('/portal')->assertRedirect(route('verification.notice'));
});

it('verifies email via valid signed link, resends notification, and forbids cross-customer verification links', function () {
    Notification::fake();
    Event::fake([Verified::class]);

    $customerA = Customer::factory()->unverified()->create();
    $customerB = Customer::factory()->unverified()->create();

    $urlForA = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(30),
        ['id' => $customerA->id, 'hash' => sha1($customerA->getEmailForVerification())]
    );

    $this->actingAs($customerB, 'customer')
        ->get($urlForA)
        ->assertForbidden();

    expect($customerB->fresh()->hasVerifiedEmail())->toBeFalse();

    $this->actingAs($customerA, 'customer')
        ->post(route('verification.send'))
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($customerA, VerifyEmail::class);

    $this->actingAs($customerA, 'customer')
        ->get($urlForA)
        ->assertRedirect(route('portal.home').'?verified=1');

    expect($customerA->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CustomerRegistrationAndVerificationTest"`  
Expected: FAIL (`404` on `/register` and missing `verification.*` routes).

- [ ] **Step 3: Implement registration request/controller, email verification controller, views, and `verified` middleware on `/portal`**

- In `app/Http/Requests/CustomerAuth/RegisterCustomerRequest.php`: normalize `email` via `prepareForValidation()` (`Str::lower`), validate `name` (`required|string|max:255`), `email` (`required|string|email|max:255|unique:customers,email`), `password` (`['required', 'confirmed', Password::defaults()]`).
- In `app/Http/Controllers/CustomerAuth/RegisteredCustomerController.php`: `create(): View`; `store(RegisterCustomerRequest $request): RedirectResponse` creating `Customer`, firing `event(new Registered($customer))`, calling `Auth::guard('customer')->login($customer)`, and redirecting to `route('verification.notice', absolute: false)`.
- In `app/Http/Controllers/CustomerAuth/EmailVerificationController.php`:
  - `notice(Request $request): RedirectResponse|View` — redirect to `portal.home` if `$request->user('customer')->hasVerifiedEmail()`, else render `customer-auth.verify-email`.
  - `verify(EmailVerificationRequest $request): RedirectResponse` — `$request->fulfill()` and redirect to `route('portal.home', absolute: false).'?verified=1'`.
  - `resend(Request $request): RedirectResponse` — if already verified redirect to `portal.home`, else `$request->user('customer')->sendEmailVerificationNotification()` and `back()->with('status', 'verification-link-sent')`.
- Create `resources/views/customer-auth/register.blade.php` and `resources/views/customer-auth/verify-email.blade.php` (also add `Register` link on `login.blade.php`).
- In `routes/customer_auth.php`: register `register`, `verification.notice`, `verification.verify`, `verification.send`, and add `'verified'` to `/portal` middleware (`['auth:customer', 'verified']`).

- [ ] **Step 4: Run tests and QA**

Run: `make test && make qa`  
Expected: PASS (all existing + new registration/verification tests green; Pint/PHPStan/PHPMD exit 0).

- [ ] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 3d changes and verification output. Wait for user OK before Task 5.

---

### Task 5: Slice 3e — Customer password reset and canonical plan sync

**Files:**
- Create: `app/Http/Requests/CustomerAuth/ForgotPasswordCustomerRequest.php`
- Create: `app/Http/Requests/CustomerAuth/ResetPasswordCustomerRequest.php`
- Create: `app/Http/Controllers/CustomerAuth/PasswordResetLinkController.php`
- Create: `app/Http/Controllers/CustomerAuth/NewPasswordController.php`
- Create: `resources/views/customer-auth/forgot-password.blade.php`
- Create: `resources/views/customer-auth/reset-password.blade.php`
- Modify: `resources/views/customer-auth/login.blade.php`
- Modify: `routes/customer_auth.php`
- Modify: `docs/plans/helpdesk.md`
- Test: `tests/Feature/Auth/CustomerPasswordResetTest.php`

**Interfaces:**
- Consumes: `'customers'` password broker (`customer_password_reset_tokens`) from Task 1, `layouts.customer-auth` from Task 3
- Produces:
  - `GET /forgot-password` (`password.request`), `POST /forgot-password` (`password.email`) under `guest:customer`
  - `GET /reset-password/{token}` (`password.reset`), `POST /reset-password` (`password.store`) under `guest:customer`

- [ ] **Step 1: Write the failing test in `tests/Feature/Auth/CustomerPasswordResetTest.php`**

```php
<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

it('sends a password reset link and resets only the customer password when a staff user shares the email', function () {
    Notification::fake();

    $staff = User::factory()->agent()->create([
        'email' => 'shared-reset@example.com',
        'password' => 'original-staff-password',
    ]);
    $customer = Customer::factory()->create([
        'email' => 'shared-reset@example.com',
        'password' => 'old-customer-password',
    ]);

    $this->get('/forgot-password')->assertOk();

    $this->post('/forgot-password', ['email' => 'shared-reset@example.com'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    Notification::assertNotSentTo($staff, ResetPassword::class);

    $token = null;
    Notification::assertSentTo($customer, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    $this->get(route('password.reset', ['token' => $token, 'email' => $customer->email]))
        ->assertOk();

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $customer->email,
        'password' => 'NewCustomerPass123!',
        'password_confirmation' => 'NewCustomerPass123!',
    ])->assertRedirect(route('login'));

    expect(Hash::check('NewCustomerPass123!', $customer->fresh()->password))->toBeTrue()
        ->and(Hash::check('original-staff-password', $staff->fresh()->password))->toBeTrue();
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `make artisan cmd="test --filter=CustomerPasswordResetTest"`  
Expected: FAIL (`404` on `/forgot-password`).

- [ ] **Step 3: Implement forgot/reset requests, controllers, views, routes, and sync `docs/plans/helpdesk.md`**

- Create `ForgotPasswordCustomerRequest` (`email`: normalized lowercase, `required|string|email`) and `ResetPasswordCustomerRequest` (`token`: `required|string`, `email`: normalized lowercase, `required|string|email`, `password`: `['required', 'confirmed', Password::defaults()]`).
- In `PasswordResetLinkController`: `create(): View`; `store(ForgotPasswordCustomerRequest $request): RedirectResponse` calling `Password::broker('customers')->sendResetLink($request->only('email'))` and returning `back()->with('status', __($status))` on `Password::RESET_LINK_SENT` or `back()->withInput($request->only('email'))->withErrors(['email' => __($status)])`.
- In `NewPasswordController`: `create(Request $request, string $token): View`; `store(ResetPasswordCustomerRequest $request): RedirectResponse` calling `Password::broker('customers')->reset(...)` updating `$customer->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save()`, firing `PasswordReset($customer)`, and redirecting to `route('login')` with `status` on `Password::PASSWORD_RESET` (or validation error on `email` otherwise).
- Create `forgot-password.blade.php`, `reset-password.blade.php`, add "Forgot your password?" link to `login.blade.php`, and wire routes in `routes/customer_auth.php`.
- Update `docs/plans/helpdesk.md` § B.3 to record slices `3a–3e`, Breeze-lite customer auth (`MustVerifyEmail` + `customers` password broker), `TicketPolicy` / `MessagePolicy` / `AttachmentPolicy` + `manage-staff` Gate, and Filament UI deferred to Impl 6, linking to this plan.

- [ ] **Step 4: Run full test suite and QA gate**

Run: `make test && make qa`  
Expected: PASS (full Pest suite green; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Final checkpoint — stop for user review and optional commit**

Summarize Slice 3e and overall Impl 3 completion, including manual verification notes (`http://laravel-helpdesk.localhost/register` + Mailpit `http://localhost:8025`). Wait for user OK.
