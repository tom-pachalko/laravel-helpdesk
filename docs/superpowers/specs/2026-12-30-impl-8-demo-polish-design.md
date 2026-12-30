# Impl 8 — Demo polish (seeder, E2E happy path, README) — design

Date: 2026-12-30  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.8 (final MVP milestone)  
Related: [`2026-12-18-laravel-mechanisms-map-design.md`](./2026-12-18-laravel-mechanisms-map-design.md), [`2026-12-28-impl-7-1-attachments-design.md`](./2026-12-28-impl-7-1-attachments-design.md), [`2026-12-29-impl-7-2-events-and-mail-design.md`](./2026-12-29-impl-7-2-events-and-mail-design.md), [`2026-12-29-service-container-contracts-design.md`](./2026-12-29-service-container-contracts-design.md)

## Intent and Why

Milestones **B.1–B.7** (plus the Service Container contracts refactor) are complete and passing (`101` tests, `830` assertions). Milestone **B.8 (`Demo polish`)** closes the MVP so anyone cloning the repository can boot the Docker stack, seed realistic multi-company demo data with populated **Activity** timelines (`ticket_events`), walk every guest/customer/staff workflow immediately using documented accounts and a deterministic claimable guest tracking code, verify the end-to-end happy path via Pest, and understand the architecture from `README.md`.

Today:
- `README.md` is still the stock Laravel skeleton placeholder.
- `DatabaseSeeder` creates only one company and two bare factory tickets without `ticket_events` rows, internal notes, or second-company isolation data, and fails with a unique-constraint error if `db:seed` is run twice.
- Existing feature tests thoroughly verify individual slices, while one cross-boundary end-to-end happy-path test (`Guest → Staff → Claim → Customer Attachment Reply → Resolution`) will lock the full MVP journey together.

## Goals, Non-Goals, and Anti-Goals

### Goals

- Upgrade `Database\Seeders\DatabaseSeeder` to be **idempotent**, **Redis-queue-silent** (`Event::fakeFor(...)`), and **action-driven** so seeded tickets automatically populate accurate `ticket_events` audit rows:
  - Two companies (`Acme Support`, `Globex Industries`) demonstrating company-scoped agent isolation vs global admin visibility.
  - Three active staff users (`admin@example.com`, `agent@example.com` → *Acme*, `agent.globex@example.com` → *Globex*) and two verified customers (`customer@example.com` → *Acme*, `customer.globex@example.com` → *Globex*), all using password `password`.
  - Five representative tickets covering open/in-progress/resolved statuses, priority escalation, an `is_internal = true` staff note, a company-isolated *Globex* ticket, a general guest ticket, and an unclaimed guest ticket for `customer@example.com` with deterministic tracking token `11111111-1111-4111-8111-111111111111` ready for instant `/tickets/track` lookup and `/portal` claiming.
- Add a cross-boundary Pest feature test (`tests/Feature/HappyPath/EndToEndHelpdeskFlowTest.php`) exercising the complete lifecycle of a single ticket across Guest Livewire submission, signed guest tracking, Filament staff assignment / internal note / public reply, verified customer ticket claiming (invalidating the old guest link to `404`), customer reply with a private-disk attachment, authorized staff attachment download, resolution, `Activity` timeline rendering, and queued email notifications.
- Replace the stock `README.md` with product- and engineering-focused English documentation covering:
  - Product overview & tech stack.
  - Mermaid workflow & architecture diagram (`flowchart LR`, rendered natively on GitHub).
  - Screenshot placeholders referencing `docs/screenshots/` alongside a capture checklist in `docs/screenshots/README.md` so manual screenshots drop straight into place.
  - Quick start with Docker Compose & `Makefile` wrappers, local URLs/ports, and `make queue-work`.
  - Demo accounts table and ready-to-test guest lookup/claim token.
  - Architecture & Laravel mechanisms map (aligned with `docs/plans/helpdesk.md` § E).
  - Testing & quality gate commands (`make test`, `make test-coverage`, `make qa`, Xdebug toggles).
- Sync `docs/plans/helpdesk.md` § B.8 and verify the entire suite passes `make test && make qa`.

### Non-Goals

- Capturing or committing binary `.png` screenshots automatically (user chose Option C: placeholders in `README.md` + `docs/screenshots/` for manual capture, paired with a Mermaid workflow diagram).
- Adding Phase 2 features (Horizon, Reverb, Socialite, 2FA, webhooks, Scout) or changing existing domain rules.

### Anti-Goals (failures even if code runs)

- Enqueueing real outbound emails onto Redis / Mailpit when running `php artisan db:seed`, or leaving `Event::fake()` active globally after `$this->seed(DatabaseSeeder::class)` inside tests (must use `Event::fakeFor(...)` scoped strictly to the seeder callback).
- Crashing with `UniqueConstraintViolationException` or duplicating demo tickets when `php artisan db:seed` is executed more than once without `migrate:fresh`.
- Framing `README.md` as portfolio marketing copy rather than clean product and engineering documentation (`AGENTS.md` / `2026-12-18-laravel-mechanisms-map-design.md`).
- Breaking `tests/Feature/Domain/DatabaseSeederTest.php` backward expectations (`admin@example.com`, `agent@example.com`, `customer@example.com`, company ticket + guest ticket) or violating Pint / PHPStan level 5 / PHPMD (`make qa`).

## Constraints

- **Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm, Livewire 4 (`^4.4`), Filament v5 (`^5.0`), MySQL 9, Redis, Mailpit, Pest 5, Pint, Larastan level 5, PHPMD 3.
- **Documentation & repo language:** English (`README.md`, `docs/screenshots/README.md`, comments, test descriptions).
- **Mermaid compatibility:** Use `flowchart LR` with quoted node labels wherever labels contain parentheses, slashes, or colons so GitHub's Mermaid renderer parses without syntax errors.
- **Process:** No `git` commands executed by the agent; incremental slices with mandatory user checkpoints after each slice.

## Approaches Considered

### Approach 1 (Selected): Action-Driven Demo Seeding Inside `Event::fakeFor(...)` + Idempotent `firstOrCreate`

Create companies, staff, and customers via `firstOrCreate`, guard ticket creation against re-runs, and build demo tickets/replies/notes/assignments/transitions by invoking existing domain Actions (`CreateCustomerTicket`, `CreateGuestTicket`, `AssignTicket`, `UpdateTicketPriority`, `AddStaffMessage`, `AddCustomerReply`) inside `Event::fakeFor(fn () => ...)`, setting the deterministic `tracking_token` on the claimable guest ticket at the end.

- **Pros:** Because `RecordsTicketEvents` writes synchronously inside each Action's `DB::transaction` while outbound emails listen to `ShouldDispatchAfterCommit` Domain Events, `Event::fakeFor` suppresses 100% of Redis/Mailpit email jobs during seeding, restores the real event dispatcher immediately afterward, and generates authentic `ticket_events` timelines with zero duplicated payload logic.
- **Cons:** Requires one explicit `update(['tracking_token' => self::CLAIMABLE_GUEST_TRACKING_TOKEN])` after `CreateGuestTicket` for the predictable claim demo ticket.

### Approach 2: Direct Eloquent / Factory Inserts for Tickets, Messages, and `TicketEvent` Rows

Bypass domain Actions in `DatabaseSeeder` and manually insert `Ticket`, `Message`, and `TicketEvent` records with hand-crafted JSON `payload` arrays.

- **Pros:** Sets arbitrary column values in a single `create()` call without touching `Event::fakeFor`.
- **Cons:** Duplicates `RecordTicketEvent` payload conventions and transition rules inside `DatabaseSeeder`, risking drift between demo data and real application behavior.

**Decision:** User selected **Approach 1**, plus **Option C** for `README.md` visuals (screenshot placeholders in `docs/screenshots/` + a Mermaid workflow diagram).

---

## Detailed Design

### 1. User-Decided Decisions

1. **Visuals in `README.md` (Option C + Mermaid):**
   - Include a native GitHub-rendered **Mermaid `flowchart LR`** illustrating the guest, customer portal, staff Filament panel, transactional actions, private storage, and Redis → Mailpit queue flow.
   - Provide structured **screenshot placeholders** pointing to `docs/screenshots/` (with `docs/screenshots/README.md` documenting exact filenames and capture instructions for manual screenshots).
2. **Expanded Demo Dataset:**
   - 2 companies (`Acme Support`, `Globex Industries`), 3 staff accounts (`admin@example.com`, `agent@example.com`, `agent.globex@example.com`), 2 customer accounts (`customer@example.com`, `customer.globex@example.com`), 5 tickets with populated `ticket_events` timelines, an internal note, and a deterministic claimable guest ticket (`customer@example.com` + `11111111-1111-4111-8111-111111111111`).
3. **Seeder Architecture (Approach 1):**
   - Idempotent `firstOrCreate` + real ticket Actions wrapped in `Event::fakeFor(...)`.

### 2. Idempotent Action-Driven `DatabaseSeeder` (`database/seeders/DatabaseSeeder.php`)

- Public constant:
  - `public const string CLAIMABLE_GUEST_TRACKING_TOKEN = '11111111-1111-4111-8111-111111111111';`
  - `private const string SENTINEL_SUBJECT = 'Cannot reset password in portal';`
- **Companies (`Company::query()->firstOrCreate(['name' => ...])`):**
  1. `Acme Support`
  2. `Globex Industries`
- **Staff (`User::query()->firstOrCreate(['email' => ...], [...])`):**
  1. `admin@example.com` — `Demo Admin`, `Role::Admin`, `is_active = true`, password `'password'`.
  2. `agent@example.com` — `Demo Agent`, `Role::Agent`, `is_active = true`, password `'password'`, synced via `syncWithoutDetaching([$acme->id])`.
  3. `agent.globex@example.com` — `Globex Agent`, `Role::Agent`, `is_active = true`, password `'password'`, synced via `syncWithoutDetaching([$globex->id])`.
- **Customers (`Customer::query()->firstOrCreate(['email' => ...], [...])`):**
  1. `customer@example.com` — `Demo Customer`, `company_id = $acme->id`, verified (`email_verified_at = now()`), password `'password'`.
  2. `customer.globex@example.com` — `Globex Customer`, `company_id = $globex->id`, verified (`email_verified_at = now()`), password `'password'`.
- **Tickets (guarded by `if (Ticket::query()->where('subject', self::SENTINEL_SUBJECT)->exists()) { return; }`, executed inside `Event::fakeFor(function () use (...): void { ... })`):**
  1. **Acme High-Priority Active Ticket (`InProgress`):**
     - `CreateCustomerTicket` (`customer@example.com`, subject `self::SENTINEL_SUBJECT`, body `"I requested a password reset link twice, but the token says invalid when I submit the new password."`).
     - `AssignTicket` (`assignee: $acmeAgent`, `actor: $admin`).
     - `UpdateTicketPriority` (`TicketPriority::High`, `actor: $acmeAgent`).
     - `AddStaffMessage` (`staff: $acmeAgent`, `isInternal: true`, body `"Checked Mailpit logs — customer clicked the older link after requesting a second reset token."`).
     - `AddStaffMessage` (`staff: $acmeAgent`, `isInternal: false`, `nextStatus: TicketStatus::InProgress`, body `"Please use the most recent reset email — requesting a new link invalidates previous tokens. Let us know if that works."`).
  2. **Acme Resolved Ticket (`Resolved`):**
     - `CreateCustomerTicket` (`customer@example.com`, subject `"Monthly invoice PDF layout"`, body `"Could we include our EU VAT number in the billing header?"`).
     - `AssignTicket` (`assignee: $acmeAgent`, `actor: $admin`).
     - `AddStaffMessage` (`staff: $acmeAgent`, `isInternal: false`, `nextStatus: TicketStatus::InProgress`, body `"We updated your company billing profile with the VAT number."`).
     - `AddCustomerReply` (`customer: $acmeCustomer`, body `"Confirmed — the latest invoice looks right. Thank you!"`).
     - `AddStaffMessage` (`staff: $acmeAgent`, `isInternal: false`, `nextStatus: TicketStatus::Resolved`, body `"Glad to help! Marking this request as resolved."`).
  3. **Globex Scoped Ticket (`Open`):**
     - `CreateCustomerTicket` (`customer.globex@example.com`, subject `"SSO SAML metadata rotation"`, body `"We are rotating our IdP signing certificate next Monday."`).
     - `AssignTicket` (`assignee: $globexAgent`, `actor: $admin`).
  4. **General Unclaimed Guest Ticket (`Open`):**
     - `CreateGuestTicket` (`requesterName: 'Guest User'`, `requesterEmail: 'guest@example.com'`, `subject: 'Guest inquiry about enterprise SLA'`, `body: 'Do enterprise plans include 24/7 weekend response times?'`).
  5. **Claimable Guest Ticket for `customer@example.com` (`Open`, deterministic token):**
     - `CreateGuestTicket` (`requesterName: 'Demo Customer'`, `requesterEmail: 'customer@example.com'`, `subject: 'Pre-signup migration question'`, `body: 'I submitted this before logging in — can I attach this thread to my portal account?'`).
     - If `Ticket::query()->where('tracking_token', self::CLAIMABLE_GUEST_TRACKING_TOKEN)->doesntExist()`, update `$claimableTicket->update(['tracking_token' => self::CLAIMABLE_GUEST_TRACKING_TOKEN])`.

### 3. Seeder & End-to-End Happy-Path Tests

- **Update `tests/Feature/Domain/DatabaseSeederTest.php`:**
  - Verify all 5 accounts, 2 companies, 5 tickets (including internal note, populated `TicketEvent` rows, and the claimable guest ticket with `DatabaseSeeder::CLAIMABLE_GUEST_TRACKING_TOKEN`), zero queued emails during seeding (`Mail::fake()` → `Mail::assertNothingQueued()`), event dispatcher restoration after seeding (a subsequent `CreateGuestTicket` queues `TicketCreatedMail`), and idempotency when `$this->seed(DatabaseSeeder::class)` runs twice in a row.
- **Create `tests/Feature/HappyPath/EndToEndHelpdeskFlowTest.php`:**
  - Single cohesive end-to-end journey test (`Storage::fake('local')`, `Mail::fake()`) verifying:
    1. Anonymous guest submits a ticket via Livewire `SubmitTicketForm` → `TicketCreatedMail` queued; signed `/tickets/track/{trackingToken}` renders `200`.
    2. Scoped active `Agent` opens Filament `ViewTicket`, runs `assignToMe` (no self-assign email), submits an internal note (no email; still invisible on guest tracking view), and submits a public reply transitioning `Open → InProgress` (exactly one `StaffRepliedToTicketMail` queued).
    3. Verified `Customer` (same email, belonging to the agent's `Company`) claims the ticket via Livewire `ClaimTicketForm` → old guest signed URL now returns `404`; customer posts a reply with a valid PDF attachment via Livewire `TicketThread` (re-asserting `CustomerRepliedToTicketMail` queued to the assigned agent and `portal.attachments.download` returns `200` with `Content-Disposition: attachment`).
    4. `Agent` downloads the customer's PDF via `staff.attachments.download` (`200`), transitions status to `Resolved` via `ViewTicket` `changeStatus` action (`TicketStatusChangedMail` queued), and `ViewTicket` renders the complete chronological `Activity` timeline.

### 4. `README.md`, `docs/screenshots/README.md`, and `docs/plans/helpdesk.md`

- **`README.md` structure:**
  1. Title & overview of the three surfaces: Public Guest Portal (`/` & `/tickets/track`), Authenticated Customer Portal (`/portal`, `customer` guard), and Company-Scoped Staff Panel (`/admin`, Filament v5, `web` guard).
  2. Tech stack summary table.
  3. Mermaid `flowchart LR` diagram of the request, domain action, private storage, audit log, and Redis → Mailpit queue flow.
  4. Quick start (`make up`, Composer/key setup if fresh clone, `make artisan cmd="migrate --seed"`, `make frontend`, `make queue-work`), local URLs & ports table (`http://laravel-helpdesk.localhost`, `/admin`, `http://localhost:8025`, `http://localhost:8081`, `localhost:3306`), and one-stack port convention note.
  5. Demo accounts table + ready-to-test guest lookup & claim walkthrough (`customer@example.com` + `11111111-1111-4111-8111-111111111111`).
  6. Screenshots section with 4 Markdown image placeholders (`docs/screenshots/01-guest-portal.png`, `docs/screenshots/02-customer-portal.png`, `docs/screenshots/03-staff-ticket-queue.png`, `docs/screenshots/04-staff-ticket-view.png`) and pointer to `docs/screenshots/README.md`.
  7. Architecture & Laravel mechanisms summary table (Contracts & DI, Dual Guards & Brokers, Policies & Company Scope, Transactional Actions & State Machine, Private UUID Attachments, After-Commit Events & Queued Redis Mail, `preventLazyLoading` & Query Scopes).
  8. Makefile & quality gate reference (`make test`, `make test-coverage`, `make qa`, `make pint`, `make phpstan`, `make phpmd`, `make xdebug-on` / `make xdebug-off`).
- **`docs/screenshots/README.md`:**
  - Lists the 4 expected `.png` filenames, suggested viewport (`1440x900`), and exact seeded URL/account to open for each shot.
- **`docs/plans/helpdesk.md`:**
  - Update § B.8 (`Demo polish`) with the delivered summary and link to the Impl 8 implementation plan.

### 5. What Is Left to the Builder / Implementation Plan

- Exact prose formatting in `README.md` and `docs/screenshots/README.md`.
- Slice decomposition:
  - **Slice 8a:** Idempotent action-driven `DatabaseSeeder` + expanded `DatabaseSeederTest` + `EndToEndHelpdeskFlowTest` + `make test && make qa`.
  - **Slice 8b:** `README.md` (with Mermaid workflow diagram, quick start, demo accounts, screenshot placeholders, and Laravel mechanisms map) + `docs/screenshots/README.md` + `docs/plans/helpdesk.md` § B.8 sync + final `make test && make qa` and Senior Code Reviewer pass.
