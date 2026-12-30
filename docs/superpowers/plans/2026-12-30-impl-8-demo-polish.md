# Impl 8 — Demo Polish Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Deliver an idempotent, Redis-silent, action-driven multi-company `DatabaseSeeder` with populated `ticket_events` timelines and a deterministic claimable guest token, a cross-boundary E2E happy-path Pest test, and complete product/engineering `README.md` documentation (with Mermaid workflow diagram and screenshot placeholders) across slices 8a–8b.

**Architecture:** Build demo companies, staff, and customers via `firstOrCreate` in `DatabaseSeeder`, then create five representative tickets (active, resolved, company-isolated, general guest, and claimable guest with token `11111111-1111-4111-8111-111111111111`) by invoking real ticket Actions inside `Event::fakeFor(...)` so `RecordsTicketEvents` writes authentic audit rows without queueing emails onto Redis. Pin the entire MVP user journey in `EndToEndHelpdeskFlowTest` and document setup, demo accounts, Mermaid architecture flow, screenshot placeholders (`docs/screenshots/`), and Laravel mechanisms in `README.md`.

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Livewire 4 (`^4.4`), Filament v5 (`^5.0`), MySQL 9, Redis, Mailpit, Pest 5, Laravel Pint, Larastan (level 5), PHPMD 3 (`make test`, `make qa`).

**Spec:** [`docs/superpowers/specs/2026-12-30-impl-8-demo-polish-design.md`](../specs/2026-12-30-impl-8-demo-polish-design.md)

## Global Constraints

- Framework & runtime: Laravel 13 (`^13.17`), Livewire 4 (`^4.4`), and Filament v5 (`^5.0`) on PHP 8.5-fpm via Makefile wrappers (`make test`, `make qa`, `make artisan cmd="..."`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Pause after each slice/task, summarize changes and verification output, and wait for explicit user OK before starting the next slice.
- `DatabaseSeeder` must wrap ticket/message/assignment/transition Action calls in `Event::fakeFor(...)` (never bare `Event::fake()`) so zero outbound emails are queued during `db:seed` and the real event dispatcher is restored immediately afterward.
- `DatabaseSeeder` must be idempotent: running `db:seed` twice without `migrate:fresh` must not throw unique-constraint errors or duplicate seeded tickets.
- Keep `README.md` and `docs/screenshots/README.md` in clean product/engineering English (no portfolio marketing phrasing), with quoted Mermaid `flowchart LR` node labels so GitHub renders the diagram cleanly.
- Keep `make test` and `make qa` (Pint, Larastan level 5, fresh-AST PHPMD) green throughout.

## Review Focus

1. **Redis-silent seeding & event dispatcher restoration (`Event::fakeFor`):** Running `DatabaseSeeder` queues **zero** mailables, writes authentic `TicketEvent` audit rows for every seeded ticket, and leaves Laravel's real `Event` dispatcher intact so subsequent ticket actions in the same process still queue `TicketCreatedMail` (pinned in Task 1).
2. **Idempotent re-seeding without unique violations or duplicate tickets:** Executing `$this->seed(DatabaseSeeder::class)` twice in a row produces the exact same counts (`2` companies, `3` staff users, `2` customers, `5` tickets) and preserves `DatabaseSeeder::CLAIMABLE_GUEST_TRACKING_TOKEN` (`11111111-1111-4111-8111-111111111111`) ready for guest lookup & portal claiming (pinned in Task 1).
3. **Multi-company scope isolation on seeded accounts:** Seeded `agent@example.com` (*Acme*) sees *Acme* and company-less guest tickets via `Ticket::visibleTo()` but **cannot** see the *Globex* ticket, while `agent.globex@example.com` sees *Globex* and guest tickets, and `admin@example.com` sees all 5 (pinned in Task 1).
4. **End-to-end guest → staff → customer claim → attachment → resolution lifecycle:** Once a customer claims an unclaimed guest ticket in `/portal`, the previously valid signed guest tracking link immediately returns `404`, internal notes remain hidden from both guest tracking and `/portal`, private attachments download under `Content-Disposition: attachment` for both customer and assigned agent, and single-mail / self-assign suppression rules hold across the whole flow (pinned in Task 1).
5. **Documentation accuracy against real Makefile, routes, credentials, and Mermaid syntax:** Every `make` target, local port/URL (`http://laravel-helpdesk.localhost`, `/admin`, `:8025`, `:8081`, `:3306`), demo email/password/token (`11111111-1111-4111-8111-111111111111`), and `docs/screenshots/*.png` path in `README.md` matches the actual codebase and `docs/screenshots/README.md` (verified in Task 2).

## File Map

| Path | Responsibility |
|------|----------------|
| `database/seeders/DatabaseSeeder.php` | Idempotent multi-company demo seeder using ticket Actions inside `Event::fakeFor(...)` + `CLAIMABLE_GUEST_TRACKING_TOKEN` |
| `tests/Feature/Domain/DatabaseSeederTest.php` | Verify seeded companies/accounts/tickets/events, company visibility isolation, zero queued mail, dispatcher restoration, idempotency, and claimability of `CLAIMABLE_GUEST_TRACKING_TOKEN` |
| `tests/Feature/HappyPath/EndToEndHelpdeskFlowTest.php` | Full cross-surface MVP happy-path test (Guest Livewire → Signed Tracking → Filament Staff → Customer Claim & Attachment Reply → Staff Download & Resolution) |
| `README.md` | Product & engineering README: overview, stack, Mermaid `flowchart LR` diagram, quick start, demo accounts & claim token, screenshot placeholders, Laravel mechanisms map, QA commands |
| `docs/screenshots/README.md` | Capture guide listing the 4 expected `.png` filenames, `1440x900` viewport suggestion, and seeded account/URL for each screenshot |
| `docs/plans/helpdesk.md` | Sync § B.8 (`Demo polish`) summary and link this plan |

---

### Task 1: Slice 8a — Idempotent multi-company `DatabaseSeeder` (`Event::fakeFor`) and cross-boundary `EndToEndHelpdeskFlowTest`

**Files:**
- Modify: `database/seeders/DatabaseSeeder.php`
- Modify: `tests/Feature/Domain/DatabaseSeederTest.php`
- Create: `tests/Feature/HappyPath/EndToEndHelpdeskFlowTest.php`

**Interfaces:**
- Consumes: `CreateCustomerTicket`, `CreateGuestTicket`, `AssignTicket`, `UpdateTicketPriority`, `AddStaffMessage`, `AddCustomerReply`, `ClaimGuestTicket`, `SubmitTicketForm`, `ClaimTicketForm`, `TicketThread`, `ViewTicket`
- Produces:
  - `DatabaseSeeder::CLAIMABLE_GUEST_TRACKING_TOKEN = '11111111-1111-4111-8111-111111111111'`
  - Seeded accounts (password `'password'`): `admin@example.com`, `agent@example.com`, `agent.globex@example.com`, `customer@example.com`, `customer.globex@example.com`

- [x] **Step 1: Expand `tests/Feature/Domain/DatabaseSeederTest.php` and create `tests/Feature/HappyPath/EndToEndHelpdeskFlowTest.php`**

Update `tests/Feature/Domain/DatabaseSeederTest.php`:

```php
<?php

use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateGuestTicket;
use App\Enums\TicketStatus;
use App\Mail\TicketCreatedMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Mail;

it('seeds idempotent multi-company demo data with ticket_events, company isolation, claimable guest token, and zero queued mail', function () {
    Mail::fake();

    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    Mail::assertNothingQueued();

    $admin = User::query()->where('email', 'admin@example.com')->sole();
    $acmeAgent = User::query()->where('email', 'agent@example.com')->sole();
    $globexAgent = User::query()->where('email', 'agent.globex@example.com')->sole();
    $acmeCustomer = Customer::query()->where('email', 'customer@example.com')->sole();
    $globexCustomer = Customer::query()->where('email', 'customer.globex@example.com')->sole();

    expect(Company::query()->count())->toBe(2)
        ->and(User::query()->count())->toBe(3)
        ->and(Customer::query()->count())->toBe(2)
        ->and(Ticket::query()->count())->toBe(5)
        ->and(Message::query()->where('is_internal', true)->count())->toBe(1)
        ->and(Ticket::query()->where('status', TicketStatus::Resolved)->count())->toBe(1)
        ->and(TicketEvent::query()->count())->toBeGreaterThanOrEqual(12)
        ->and(Ticket::query()->visibleTo($admin)->count())->toBe(5)
        ->and(Ticket::query()->visibleTo($acmeAgent)->count())->toBe(4)
        ->and(Ticket::query()->visibleTo($globexAgent)->count())->toBe(3)
        ->and($globexCustomer->company_id)->not->toBe($acmeCustomer->company_id);

    // Claimable guest ticket works immediately with documented token
    $claimed = app(ClaimGuestTicket::class)->execute($acmeCustomer, DatabaseSeeder::CLAIMABLE_GUEST_TRACKING_TOKEN);
    expect($claimed)->not->toBeNull()
        ->and($claimed?->customer_id)->toBe($acmeCustomer->id)
        ->and($claimed?->tracking_token)->toBeNull();

    // Real Event dispatcher was restored after Event::fakeFor
    app(CreateGuestTicket::class)->execute('Post Seed Guest', 'postseed@example.com', 'Dispatcher check', 'Body');
    Mail::assertQueued(TicketCreatedMail::class, 1);
});
```

Create `tests/Feature/HappyPath/EndToEndHelpdeskFlowTest.php`:

```php
<?php

use App\Enums\TicketStatus;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Livewire\Guest\SubmitTicketForm;
use App\Livewire\Portal\ClaimTicketForm;
use App\Livewire\Portal\TicketThread;
use App\Mail\CustomerRepliedToTicketMail;
use App\Mail\StaffRepliedToTicketMail;
use App\Mail\TicketCreatedMail;
use App\Mail\TicketStatusChangedMail;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('completes the full guest -> staff -> customer claim -> private attachment -> resolution happy path', function () {
    Storage::fake('local');
    Mail::fake();

    $company = Company::factory()->create(['name' => 'Acme Support']);
    $agent = User::factory()->agent()->create(['name' => 'Anna Agent', 'email' => 'anna.agent@example.com']);
    $agent->companies()->attach($company);

    $customer = Customer::factory()->create([
        'company_id' => $company->id,
        'name' => 'Clara Customer',
        'email' => 'clara@example.com',
    ]);

    // 1. Guest submits ticket on /
    Livewire::test(SubmitTicketForm::class)
        ->set('requesterName', 'Clara Before Login')
        ->set('requesterEmail', 'CLARA@example.com')
        ->set('subject', 'Webhook signature mismatch')
        ->set('body', 'Getting 401 on incoming webhook verification.')
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = Ticket::query()->sole();
    $guestToken = (string) $ticket->tracking_token;
    $signedGuestUrl = URL::signedRoute('tickets.track', ['trackingToken' => $guestToken]);

    Mail::assertQueued(TicketCreatedMail::class, 1);

    get($signedGuestUrl)
        ->assertOk()
        ->assertSee('Webhook signature mismatch');

    // 2. Staff agent assigns to self, adds internal note, and posts public reply transitioning Open -> InProgress
    actingAs($agent, 'web');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('assignToMe')
        ->fillForm([
            'mode' => 'internal',
            'body' => 'INTERNAL_TRIAGE_SECRET: check HMAC header rotation.',
            'attachments' => [],
        ])
        ->call('submitMessage')
        ->fillForm([
            'mode' => 'public',
            'body' => 'Please share a sample PDF export of your webhook headers.',
            'nextStatus' => TicketStatus::InProgress->value,
            'attachments' => [],
        ])
        ->call('submitMessage');

    // No self-assign email, no internal-note email, no duplicate status email — only 1 StaffRepliedToTicketMail
    Mail::assertQueuedCount(2);
    Mail::assertQueued(StaffRepliedToTicketMail::class, 1);

    // Guest tracking shows public reply but never internal note
    auth()->forgetGuards();
    get($signedGuestUrl)
        ->assertOk()
        ->assertSee('Please share a sample PDF export')
        ->assertDontSee('INTERNAL_TRIAGE_SECRET');

    // 3. Verified customer logs in, claims ticket (invalidating guest link), and replies with private PDF attachment
    actingAs($customer, 'customer');

    Livewire::test(ClaimTicketForm::class)
        ->set('trackingToken', $guestToken)
        ->call('claim')
        ->assertRedirect(route('portal.tickets.show', $ticket));

    // Old signed guest URL now returns 404
    get($signedGuestUrl)->assertNotFound();

    Livewire::test(TicketThread::class, ['ticket' => $ticket->fresh()])
        ->assertSee('Please share a sample PDF export')
        ->assertDontSee('INTERNAL_TRIAGE_SECRET')
        ->set('body', 'Attached the failing webhook headers report.')
        ->set('attachments', [
            UploadedFile::fake()->create('headers-report.pdf', 64, 'application/pdf'),
        ])
        ->call('submitReply')
        ->assertHasNoErrors();

    Mail::assertQueued(CustomerRepliedToTicketMail::class, function (CustomerRepliedToTicketMail $mail): bool {
        return $mail->hasTo('anna.agent@example.com');
    });

    $attachment = $ticket->attachments()->sole();
    get(route('portal.attachments.download', $attachment))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // 4. Assigned agent downloads attachment, resolves ticket, and sees full Activity timeline
    auth()->forgetGuards();
    actingAs($agent, 'web');

    get(route('staff.attachments.download', $attachment))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    Livewire::test(ViewTicket::class, ['record' => $ticket->getRouteKey()])
        ->callAction('changeStatus', ['status' => TicketStatus::Resolved->value])
        ->assertSeeInOrder([
            'Ticket created',
            'Assigned to Anna Agent',
            'Internal note added',
            'Public reply posted',
            'Status changed from Open to In Progress',
            'Ticket claimed by customer account',
            'Customer reply posted (1 attachment)',
            'Status changed from In Progress to Resolved',
        ]);

    Mail::assertQueued(TicketStatusChangedMail::class, 1);
    expect($ticket->fresh()->status)->toBe(TicketStatus::Resolved);
});
```

- [x] **Step 2: Run the targeted tests to verify RED**

Run: `make artisan cmd="test tests/Feature/Domain/DatabaseSeederTest.php tests/Feature/HappyPath/EndToEndHelpdeskFlowTest.php"`
Expected: `DatabaseSeederTest` FAILS (`Undefined constant DatabaseSeeder::CLAIMABLE_GUEST_TRACKING_TOKEN` / unique constraint on second seed).

- [x] **Step 3: Implement the idempotent, action-driven `DatabaseSeeder` in `database/seeders/DatabaseSeeder.php`**

- Add `public const string CLAIMABLE_GUEST_TRACKING_TOKEN = '11111111-1111-4111-8111-111111111111';` and `private const string SENTINEL_SUBJECT = 'Cannot reset password in portal';`.
- Seed `Acme Support` and `Globex Industries` via `Company::query()->firstOrCreate(['name' => ...])`.
- Seed `admin@example.com`, `agent@example.com`, and `agent.globex@example.com` via `User::query()->firstOrCreate(['email' => ...], [...])` (`Hash::make('password')`, `email_verified_at => now()`, `is_active => true`), attaching companies with `syncWithoutDetaching`.
- Seed `customer@example.com` (*Acme*) and `customer.globex@example.com` (*Globex*) via `Customer::query()->firstOrCreate(['email' => ...], [...])` (`Hash::make('password')`, `email_verified_at => now()`).
- Return early if `Ticket::query()->where('subject', self::SENTINEL_SUBJECT)->exists()`.
- Otherwise wrap the 5 demo ticket workflows from the spec inside `Event::fakeFor(function () use (...): void { ... })` using `app(CreateCustomerTicket::class)`, `app(CreateGuestTicket::class)`, `app(AssignTicket::class)`, `app(UpdateTicketPriority::class)`, `app(AddStaffMessage::class)`, and `app(AddCustomerReply::class)`, updating the 5th ticket's `tracking_token` to `self::CLAIMABLE_GUEST_TRACKING_TOKEN`.

- [x] **Step 4: Run full test suite and quality gate**

Run: `make test && make qa`
Expected: PASS (102 passed tests; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — stop for user review and optional commit**

Summarize Slice 8a changes and verification output. Wait for user OK before Task 2.

---

### Task 2: Slice 8b — Product/engineering `README.md` (with Mermaid flow & screenshot placeholders), `docs/screenshots/README.md`, and `docs/plans/helpdesk.md` § B.8 sync

**Files:**
- Modify: `README.md`
- Create: `docs/screenshots/README.md`
- Modify: `docs/plans/helpdesk.md`

**Interfaces:**
- Consumes: `Makefile` targets, `DatabaseSeeder` accounts & `CLAIMABLE_GUEST_TRACKING_TOKEN` (`11111111-1111-4111-8111-111111111111`), Docker Compose service URLs/ports (`http://laravel-helpdesk.localhost`, `/admin`, `:8025`, `:8081`, `:3306`)
- Produces: Complete `README.md`, `docs/screenshots/README.md`, and updated `docs/plans/helpdesk.md` § B.8

- [ ] **Step 1: Write `docs/screenshots/README.md` capture checklist**

Document the 4 expected screenshot files (`01-guest-portal.png`, `02-customer-portal.png`, `03-staff-ticket-queue.png`, `04-staff-ticket-view.png`), recommended `1440x900` viewport, and exact seeded route/account for each shot.

- [ ] **Step 2: Replace stock `README.md` with complete product & engineering documentation**

Include:
1. Title & three-surface overview (Public Guest Portal `/` & `/tickets/track`, Authenticated Customer Portal `/portal`, Company-Scoped Filament v5 Staff Panel `/admin`).
2. Tech Stack table (PHP 8.5-fpm, Laravel 13, Livewire 4, Filament v5, Tailwind CSS v4 + Vite, MySQL 9, Redis, Mailpit, Adminer, Pest 5, Pint, Larastan level 5, PHPMD 3).
3. Mermaid `flowchart LR` diagram (with quoted labels) depicting Guest / Customer / Staff → Actions (`DB::transaction` + `ticket_events` + private `'local'` attachments) → `ShouldDispatchAfterCommit` Domain Events → Redis Queue (`make queue-work`) → Mailpit.
4. Quick Start (`make up`, initial `make composer cmd="install"` & `make artisan cmd="key:generate"` when needed, `make artisan cmd="migrate --seed"`, `make frontend`, `make queue-work`) and local URLs/ports table (`http://laravel-helpdesk.localhost`, `/admin`, `http://localhost:8025`, `http://localhost:8081`, `localhost:3306`).
5. Demo Accounts table (`admin@example.com`, `agent@example.com`, `agent.globex@example.com`, `customer@example.com`, `customer.globex@example.com`, password `password`) + guest tracking & one-click claim walkthrough (`customer@example.com` + `11111111-1111-4111-8111-111111111111`).
6. Screenshots section with the 4 `docs/screenshots/0*-*.png` placeholders and link to `docs/screenshots/README.md`.
7. Architecture & Laravel Mechanisms table (Service Container Contracts & `AppServiceProvider::register()`, Dual Session Guards & Password Brokers, Company-Scoped Policies & Gates, Transactional Actions & Status State Machine, Private UUID Attachments, After-Commit Events & Queued Redis Mail, `Model::preventLazyLoading()` & Query Scopes).
8. Makefile & Quality Gate reference (`make test`, `make test-coverage`, `make qa`, `make pint`, `make pint-fix`, `make phpstan`, `make phpmd`, `make xdebug-on` / `make xdebug-off`).

- [ ] **Step 3: Sync `docs/plans/helpdesk.md` § B.8**

Update § B.8 (`8. Demo polish`) to summarize the delivered multi-company idempotent demo seeder, cross-boundary E2E happy-path Pest test, `README.md` (stack, quick start, demo accounts & claimable token, Mermaid flow, screenshot placeholders, Laravel mechanisms map), and link [`docs/superpowers/plans/2026-12-30-impl-8-demo-polish.md`](../superpowers/plans/2026-12-30-impl-8-demo-polish.md).

- [ ] **Step 4: Run full test suite and quality gate**

Run: `make test && make qa`
Expected: PASS (102 passed tests; Pint, Larastan level 5, and PHPMD exit 0).

- [ ] **Step 5: Checkpoint — run final Senior Code Reviewer pass and present MVP completion summary**

Run Senior Code Reviewer subagent across Impl 8 (verifying every command, URL, account, Mermaid diagram, and test against the spec & codebase) and present final summary for user review and commit.
