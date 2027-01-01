# Laravel Helpdesk

[![CI](https://github.com/tom-pachalko/laravel-helpdesk/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/tom-pachalko/laravel-helpdesk/actions/workflows/ci.yml)

Multi-surface customer support helpdesk built with **Laravel 13**, **Livewire 4**, **Filament v5**, **MySQL 9**, and **Redis**.

The application separates customer and staff identities across dedicated session guards, enforces company-scoped ticket visibility through Laravel Policies, stores conversation attachments on a private non-public disk, logs transactional audit events (`ticket_events`), and delivers outbound email notifications asynchronously via Redis queues to Mailpit.

---

## Surfaces & Capabilities

- **Public Guest Portal (`/` & `/tickets/track`)** — Rate-limited anonymous ticket submission without an account, email + tracking-code lookup, and cryptographically signed read-only status threads (`/tickets/track/{trackingToken}`) that never expose internal staff notes or bearer file download links.
- **Customer Portal (`/portal`, `customer` guard)** — Dedicated `Customer` authentication (`MustVerifyEmail`, isolated `customers` password reset broker), ticket list with lifecycle filters (*All*, *Open*, *Resolved & Closed*), replies from any status (automatically reopening `waiting_customer`/`resolved` → `in_progress` and `closed` → `open`), private attachment uploads/downloads, and verified guest-ticket claiming (clearing the public `tracking_token` so claimed threads require authentication).
- **Company Staff Panel (`/admin`, Filament v5, `web` guard)** — `Admin` and company-scoped `Agent` workflows (`EnsureActiveStaffUser` offboarding middleware), filtered ticket queue, one-click *Assign to me*, public replies with optional status transitions, confidential internal notes (`is_internal = true`), private attachments, chronological **Activity** timeline, read-only company-scoped customer directory for agents, and admin-only customer-company assignment plus company/staff CRUD with automatic cleanup of incompatible assignees.

---

## Tech Stack

| Layer | Technology |
|-------|------------|
| Runtime & Web | PHP 8.5-fpm (`phpredis`, `PCOV`, toggleable `Xdebug`), Nginx (Docker Compose) |
| Framework | Laravel 13 (`^13.17`) |
| Customer & Guest UI | Livewire 4 (`^4.4`), Blade, Tailwind CSS v4, Vite |
| Staff Backoffice | Filament v5 (`^5.0`) |
| Database | MySQL 9 (Adminer UI on `:8081`, host port `:3306`) |
| Queue & Cache | Redis (`QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`) |
| Local Mail Sink | Mailpit (SMTP `:1025`, Web UI `:8025`) |
| Testing & Quality | Pest 5, Laravel Pint, Larastan (PHPStan level 5), PHPMD 3 |

---

## System Workflow

```mermaid
flowchart LR
    Guest["Guest (/ & /tickets/track)"] -->|"Submit / Signed Lookup"| Actions["Domain Actions (DB::transaction)"]
    Customer["Verified Customer (/portal)"] -->|"Create / Claim / Reply + Files"| Actions
    Staff["Active Staff (/admin Filament v5)"] -->|"Assign / Reply / Internal Note / Status"| Actions

    Actions -->|"Synchronous Contract"| Audit["ticket_events Audit Timeline"]
    Actions -->|"UUID Path Contract"| Storage["Private Disk (storage/app/private)"]
    Actions -->|"ShouldDispatchAfterCommit"| Events["Domain Events & Auto-Discovered Listeners"]

    Events -->|"ShouldQueue Mailables"| Redis["Redis Queue (make queue-work)"]
    Redis -->|"SMTP :1025"| Mailpit["Mailpit (:8025)"]
```

---

## Quick Start

> **Port convention:** This stack binds host ports `80`, `3306`, `8025`, and `8081` (plus `1025`). Stop any other local Compose stack occupying those ports before starting.

1. **Start the Docker Compose stack** (automatically copies `.env.example` → `.env` if missing):
   ```bash
   make up
   ```
2. **Install PHP dependencies and generate the application key** (first run only):
   ```bash
   make composer cmd="install"
   make artisan cmd="key:generate"
   ```
3. **Run database migrations and seed multi-company demo data:**
   ```bash
   make artisan cmd="migrate --seed"
   ```
4. **Build frontend assets:**
   ```bash
   make frontend
   ```
5. **Run the Redis queue worker** (in a separate terminal when testing email delivery to Mailpit):
   ```bash
   make queue-work
   ```

### Local Service URLs

| Service | URL / Host | Notes |
|---------|------------|-------|
| Guest & Customer Portal | http://laravel-helpdesk.localhost | Map `127.0.0.1 laravel-helpdesk.localhost` in `/etc/hosts` if your OS does not auto-resolve `*.localhost` |
| Customer Sign-In | http://laravel-helpdesk.localhost/login | `customer` guard (`customers` table) |
| Staff Admin Panel | http://laravel-helpdesk.localhost/admin | `web` guard (`users` table, active `agent` / `admin`) |
| Mailpit Web UI | http://localhost:8025 | Inspect queued emails delivered by `make queue-work` |
| Adminer | http://localhost:8081 | System: `MySQL`, Server: `mysql`, User: `laravel`, Password: `secret`, DB: `laravel_helpdesk` |
| MySQL (host client) | `localhost:3306` | Database `laravel_helpdesk` (`laravel` / `secret`) |

---

## Demo Accounts & Sample Workflows

`make artisan cmd="migrate --seed"` is idempotent and suppresses outbound Redis mail jobs via `Event::fakeFor(...)` while recording full `ticket_events` timelines. All demo accounts use password **`password`**.

| Role / Guard | Email | Password | Company Scope | Entry URL |
|--------------|-------|----------|---------------|-----------|
| **Admin** (`web`) | `admin@example.com` | `password` | Global (all companies + unassigned) | `/admin` |
| **Agent** (`web`) | `agent@example.com` | `password` | `Acme Support` + company-less tickets | `/admin` |
| **Agent** (`web`) | `agent.globex@example.com` | `password` | `Globex Industries` + company-less tickets | `/admin` |
| **Customer** (`customer`) | `customer@example.com` | `password` | `Acme Support` (own tickets only) | `/portal` |
| **Customer** (`customer`) | `customer.globex@example.com` | `password` | `Globex Industries` (own tickets only) | `/portal` |

### Ready-to-Test Guest Lookup & Ticket Claim

The seeder creates an unclaimed guest ticket whose requester email matches `customer@example.com` with a deterministic tracking code:

- **Requester email:** `customer@example.com`
- **Tracking code:** `11111111-1111-4111-8111-111111111111`

You can paste those two values into `http://laravel-helpdesk.localhost/tickets/track` to open the signed guest thread, or sign in as `customer@example.com` at `/portal` and claim the ticket into the customer account (which invalidates the public guest tracking link).

---

## Screenshots

> Screenshot capture instructions and target filenames live in [`docs/screenshots/README.md`](docs/screenshots/README.md).

| Guest Ticket Submission & Lookup | Authenticated Customer Portal |
|----------------------------------|-------------------------------|
| ![Guest Portal](docs/screenshots/01-guest-portal.png) | ![Customer Portal](docs/screenshots/02-customer-portal.png) |

| Company-Scoped Staff Queue (Filament v5) | Staff Ticket Workflow & Activity Timeline |
|------------------------------------------|-------------------------------------------|
| ![Staff Ticket Queue](docs/screenshots/03-staff-ticket-queue.png) | ![Staff Ticket View](docs/screenshots/04-staff-ticket-view.png) |

---

## Architecture & Laravel Mechanisms

| Area | Implementation in Repository |
|------|------------------------------|
| **Service Container & Contracts** | Side-effect boundaries extracted into pure interfaces (`App\Contracts\Attachments\StoresMessageAttachments`, `App\Contracts\Tickets\RecordsTicketEvents`), bound explicitly in `AppServiceProvider::register()` and constructor-injected into domain Actions |
| **Dual Guards & Auth Isolation** | Separate `web` (`App\Models\User`) and `customer` (`App\Models\Customer` implementing `MustVerifyEmail`) session guards plus a dedicated `customers` password broker (`customer_password_reset_tokens`) |
| **Authorization (Policies & Gates)** | `TicketPolicy`, `MessagePolicy`, `AttachmentPolicy`, `CustomerPolicy`, `CompanyPolicy`, `UserPolicy`, and `manage-staff` Gate enforcing ownership, active-staff checks (`is_active`), internal-note secrecy, and normalized company scope (`Ticket → Customer → Company`) |
| **Transactional Actions & State Machine** | Focused action classes in `app/Actions/` wrapping writes in `DB::transaction`, backed enums (`TicketStatus`, `TicketPriority`, `Role`, `TicketEventType`, `StatusTransitionSource`), and `TransitionTicketStatus` enforcing legal transitions |
| **Private File Attachments** | Shared validation rules (`AttachmentUploadRules`: max 5 files, 10 MB, extension + magic-byte MIME whitelist), UUID storage paths on private `'local'` disk (`storage/app/private`), rollback file cleanup, and policy-gated `AttachmentDownloadController` (`Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`) |
| **After-Commit Events & Queued Mail** | Domain Events implementing `ShouldDispatchAfterCommit` paired with auto-discovered Listeners (`app/Listeners/`) and `ShouldQueue` + `ShouldQueueAfterCommit` Markdown Mailables (`#[DeleteWhenMissingModels]`), preventing pre-commit Redis races and duplicate reply/status emails |
| **N+1 Protection & Query Scopes** | `Model::preventLazyLoading(! $app->isProduction())` active in `local` and `testing`, paired with explicit eager loading and scopes (`Ticket::visibleTo()`, `open()`, `closed()`, `User::eligibleAssigneesFor()`) |

---

## Testing & Quality Gate

All day-to-day commands run inside the `helpdesk-php` container via `Makefile` wrappers:

| Command | Description |
|---------|-------------|
| `make test` | Run the full Pest test suite (SQLite in-memory, sync queue, array mailer) |
| `make test-coverage` | Generate Pest HTML coverage report in `coverage/` via PCOV |
| `make qa` | Full quality gate: `Pint --test` + `PHPStan` (level 5) + `PHPMD` |
| `make pint` / `make pint-fix` | Check or autofix code style with Laravel Pint |
| `make phpstan` | Run Larastan static analysis (`level 5`) |
| `make phpmd` | Run PHPMD 3 ruleset (`phpmd.xml`) on `app/` with a clean AST cache |
| `make queue-work` | Run foreground Redis queue worker (`php artisan queue:work`) |
| `make xdebug-on` / `make xdebug-off` | Toggle Xdebug (`port 9003`) in `helpdesk-php` (off by default for speed) |
| `make artisan cmd="..."` | Run any Artisan command inside `helpdesk-php` |
| `make down` | Stop the Docker Compose stack |
