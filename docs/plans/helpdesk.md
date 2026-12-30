# Helpdesk — delivery plan

## Direction (planning item 1 — done)

- **Product:** helpdesk — public portal (anonymous + logged-in customer) + company agent panel
- **Stack:** Laravel + **Livewire 4** (portal) + **Filament** (panel) + Fortify/Breeze-lite; **no Jetstream**; **no** Passport / RabbitMQ / Elasticsearch / full REST API in MVP
- **MVP+:** Redis (cache + queue), rate limiting, signed tracking, Enum workflow, Pest, file logs (`daily` / `stack`)
- **Phase 2:** 2FA, Socialite, Horizon, Reverb, webhooks, Scout…
- **Happy path:** guest submits ticket → agent replies in Filament → customer sees reply (mail + tracking/portal)

```mermaid
flowchart TB
  subgraph planning [Planning]
    P2[2_Agent_rules]
    P3[3_Local_env]
    P4[4_QA_tooling]
  end
  subgraph mvp [MVP_implementation]
    I1[1_Scaffold_Docker_Redis]
    I2[2_Domain_model]
    I3[3_Auth_roles]
    I4[4_Guest_portal]
    I5[5_Customer_portal]
    I6[6_Filament_panel]
    I7[7_Attachments_mail_events]
    I8[8_Seed_tests_README]
  end
  subgraph phase2 [Phase_2]
    F2[2FA_Socialite_Horizon_Reverb]
  end
  P2 --> P3 --> P4 --> I1 --> I2 --> I3 --> I4 --> I5 --> I6 --> I7 --> I8 --> F2
```

---

## A. Planning (before application code)

| # | Item | Outcome |
|---|------|---------|
| **1** | Domain, scope, technologies | This document — **done** |
| **2** | Agent collaboration rules | **Superpowers** + `AGENTS.md` + `.cursor/rules/*` — **done** |
| **3** | Local environment & services | Compose: nginx/php, MySQL, **Redis**, Mailpit, Adminer; Make; `.env.example` — **done** (files in Impl 1) |
| **4** | Tools, scripts, tests, code quality | Pest, Pint, PHPStan/Larastan, PHPMD, `make qa` / `make test` / `make test-coverage` — **done** (configs in Impl 1) |

Scaffold the app only after items 2–4 are agreed.

---

## Planning item 2: agent collaboration (Superpowers + project rules)

### Verdict

Use **Superpowers** (Cursor: `/add-plugin superpowers`) for brainstorm → plan → TDD → review → finish branch. Project-specific rules live in `AGENTS.md` and `.cursor/rules/`.

### CLI

- Agent **may** run `make` / Artisan / Composer / tests.
- Must state **what** ran and **why** (short), e.g. `Running: make test — verify guest tracking`.
- Prefer Makefile wrappers.
- Ask before destructive/irreversible ops (`migrate:fresh`, `down -v`, force push) and before first `make up` on a fresh setup if not already confirmed.
- Commit / push / PR only when the user asks.

### Process defaults

| Topic | Rule |
|-------|------|
| **TDD vs scaffolding** | TDD for domain logic (status workflow, policies, tracking, mail/queue). Pure install scaffolding (Compose, Filament require) may be install-first, then behavior tests. |
| **Worktrees** | Default from Impl 2+. Optional for Impl 1 on empty repo. |
| **Subagent vs inline** | Default **executing-plans**; subagents when tasks are large/independent or context bloats. |
| **Language** | Chat: Polish OK. Repo surface: English (rules, README, comments, Makefile, commits). UI default English. |
| **Scope lock** | No Passport, RabbitMQ, Elasticsearch, Jetstream, full Sanctum CRUD in MVP unless user approves. |
| **DoD** | Tests pass (or justified scaffold exception); Pint/PHPStan not regressing; short summary + manual check notes. |

### Layout

| Path | Role |
|------|------|
| `AGENTS.md` | Universal agent brief |
| `docs/plans/*.md` | Canonical plans (this file) |
| `.cursor/rules/*.mdc` | Cursor always-on rules |

Install Superpowers per IDE; process remains readable from `AGENTS.md` without the plugin.

---

## Planning item 3: local environment & services

### Verdict

Custom Docker Compose (not Sail), driven by a root **Makefile**: **nginx**, **php-fpm 8.5**, **MySQL 9**, **Redis** (with **phpredis** in the PHP image), **Mailpit**, **Adminer**. Xdebug installed, **off by default**. Commit a Laravel-oriented **`.env.example`** with Impl 1. Cursor always-on detail: `.cursor/rules/docker-and-makefile.mdc`.

### Convention

- **One Compose stack at a time** on host ports `80`, `3306`, `8081`, `8025`.
- Unique Docker container / network / volume names (`helpdesk-*`) so leftover containers do not clash by name.
- No shared Traefik/proxy in MVP (YAGNI).

### Services and ports

| Service | Role | Host access |
|---------|------|-------------|
| nginx | HTTP front | `http://laravel-helpdesk.localhost` (port 80); `APP_URL` matches |
| php-fpm | App runtime (uid 1000; wait for MySQL health; **phpredis**) | via nginx only |
| mysql | Primary DB | in-network `mysql`; host **`3306:3306`** for DBeaver (`localhost:3306`) |
| redis | Cache + queue | in-network `redis` (no host publish required) |
| mailpit | SMTP + UI | SMTP `mailpit:1025`; UI `http://localhost:8025` |
| adminer | DB UI | `http://localhost:8081` |

Xdebug: toggle via `make xdebug-on` / `make xdebug-off`.

### Impl 1 Docker deliverables

| Deliverable | Detail |
|-------------|--------|
| Compose services | nginx, php-fpm, MySQL, Redis, Mailpit, Adminer |
| PHP image | PHP 8.5-fpm, uid 1000, Xdebug off by default, **phpredis** |
| Naming | `helpdesk-*` containers/networks/volumes; nginx `server_name` / `APP_URL` → `laravel-helpdesk.localhost`; DB defaults → helpdesk |
| `.env` | `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `REDIS_HOST=redis` |

### Make targets (MVP)

| Target | Purpose |
|--------|---------|
| `make up` / `make down` | Start / stop the stack |
| `make xdebug-on` / `make xdebug-off` | Toggle Xdebug |
| `make frontend` | npm install + production build |
| `make pint` / `make pint-fix` | Pint check / autofix |
| `make phpstan` / `make phpmd` / `make qa` | Static analysis / quality gate |
| `make test` | Pest (all) |
| `make test-coverage` | Pest with HTML coverage (PCOV) |
| `make queue-work` | Foreground `queue:work` (Redis → Mailpit) |
| `make artisan cmd="…"` | Artisan in the php container |
| `make composer cmd="…"` | Composer in the php container |
| `make php cmd="…"` | Raw PHP in the php container |

Horizon / Reverb Make targets only after phase 2 is in scope. Ask before first `make up` on a fresh machine and before destructive ops (`migrate:fresh`, `down -v`).

### `.env.example` (keys to ship with Impl 1)

| Area | Keys / values |
|------|----------------|
| App | `APP_URL=http://laravel-helpdesk.localhost` |
| DB | `DB_HOST=mysql`, database/user/password matching Compose; host DBeaver → `localhost:3306` |
| Cache / queue | `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `REDIS_HOST=redis` |
| Mail | Mailpit SMTP host `mailpit`, port `1025` |
| Session / logging | Sensible defaults; logs `stack` / `daily` (+ `stderr` in container) |

No secrets in git; copy `.env.example` → `.env` locally.

### Layout (created in Impl 1, after planning item 4)

| Path | Role |
|------|------|
| `docker-compose.yml` + `docker/php`, `docker/nginx` | Stack definition |
| `Makefile` | Wrapper targets above |
| `.env.example` | Documented local defaults |
| `.cursor/rules/docker-and-makefile.mdc` | Agent contract (this agreement) |

### DoD for this planning item

- Services, ports, one-stack convention, and Redis/phpredis contract agreed — **done**
- Aligned with `.cursor/rules/docker-and-makefile.mdc`
- Compose / Makefile / `.env.example` files land with **MVP Impl 1** (after planning item 4)

---

## Planning item 4: tools, scripts, tests, code quality

### Verdict

MVP quality gate: **Pest** (Feature-first), **Laravel Pint**, **Larastan** (PHPStan), **PHPMD** included in **`make qa`**. Day-to-day: `make test`, `make test-coverage`, and `make qa` via Makefile (see planning item 3). Config packages and baseline files land with **Impl 1** (not before scaffold). No coverage threshold gate in MVP — report only.

### Tooling

| Tool | Role | Notes |
|------|------|--------|
| Pest | Tests | Feature tests first; Unit for small pure logic |
| Laravel Pint | Code style | `make pint` (check), `make pint-fix` (autofix) |
| Larastan / PHPStan | Static analysis | Starter level **5** at Impl 1; raise later if needed |
| PHPMD | Mess detector | In **`make qa`** with Pint + PHPStan (not optional for this MVP) |
| PCOV | Coverage driver | In PHP image; used by `make test-coverage` |

### Make surface

| Target | Behavior |
|--------|----------|
| `make test` | Pest (all) |
| `make test-coverage` | Pest with HTML coverage report (PCOV; no % gate) |
| `make pint` / `make pint-fix` | Style check / fix |
| `make phpstan` | Larastan analyse |
| `make phpmd` | PHPMD on `app/` |
| `make qa` | Pint `--test` + PHPStan + PHPMD |

Tests in CI-less local MVP: Redis queue uses sync/fake in the test env (see Impl 7). Do not silence Pint/PHPStan/PHPMD failures without discussion.

### Layout (created in Impl 1)

| Path / package | Role |
|----------------|------|
| `pestphp/pest` (+ Laravel plugin) | Test runner |
| `laravel/pint` | Style |
| `larastan/larastan` | PHPStan for Laravel |
| `phpmd/phpmd` + ruleset (e.g. `phpmd.xml`) | Mess detection |
| `phpstan.neon` (or equivalent) | Level 5 + Larastan |
| `tests/` | Pest Feature / Unit |

### DoD for this planning item

- Tooling set and `make qa` composition agreed — **done**
- Aligned with `.cursor/rules/stack-and-architecture.mdc` and Make targets from item 3
- Install/config files land with **MVP Impl 1**

---

## B. MVP implementation (in order)

### 1. Project foundation
- Laravel scaffold, git
- Custom Docker Compose + Make (**Redis** included; not Sail)
- Vite + Tailwind; `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`
- QA skeleton: Pint, PHPStan/Larastan (level 5), PHPMD, Pest; PCOV + `make test-coverage`
- GitHub Actions CI (`.github/workflows/ci.yml`) aligned with `make qa` + tests
- Logs: `stack` / `daily` (+ `stderr` in container)

### 2. Domain model
- Separate identities: `customers` (portal) vs staff `users` (`agent` | `admin`)
- `companies`, `company_user`; company membership belongs to `Customer` (`Ticket → Customer → Company`; company-less guest and unassigned-customer tickets are visible to all active agents, admin sees all)
- `tickets`, `messages`, `attachments`, `ticket_events` (schema; writers in Impl 7)
- Enums: status, priority, staff role; Status Transition Action + reopen (`closed` → `open`)
- Query scopes + eager load; `preventLazyLoading` in local/testing (see § E)
- Factories + demo seeder
- Slices 2a–2e — plan: [`docs/superpowers/plans/2026-12-18-impl-2-domain-model.md`](../superpowers/plans/2026-12-18-impl-2-domain-model.md)

### 3. Auth and roles
- Dual guards: `web` (default, staff `users`) vs `customer` (`customers`), plus dedicated `customers` password broker (`customer_password_reset_tokens`)
- Staff roles on `users` (`agent` | `admin`) + `manage-staff` Gate (`admin` only); lazy-loading-safe `TicketPolicy`, `MessagePolicy`, and `AttachmentPolicy`
- Breeze-lite customer auth (thin HTTP controllers + Form Requests + Tailwind v4 Blade): register, login (`RateLimiter`), logout, `MustVerifyEmail`, password reset, and verified `/portal` placeholder; Filament staff panel auth UI lands in Impl 6
- Slices 3a–3e — plan: [`docs/superpowers/plans/2026-12-21-impl-3-auth-and-roles.md`](../superpowers/plans/2026-12-21-impl-3-auth-and-roles.md)

### 4. Guest portal
- Livewire 4 submit form on `/` (`SubmitTicketForm`, native `rules()`, IP `RateLimiter`) + `CreateGuestTicket` Action (`customer_id = null`, `priority = medium`)
- Cryptographically signed read-only status/thread view (`GET /tickets/track/{trackingToken}`, `is_internal = false` excluded)
- Livewire 4 *email + tracking code* lookup form (`GET /tickets/track`, `TrackTicketLookupForm`, IP `RateLimiter`) redirecting to signed tracking URL
- Slices 4a–4d — plan: [`docs/superpowers/plans/2026-12-22-impl-4-guest-portal.md`](../superpowers/plans/2026-12-22-impl-4-guest-portal.md)

### 5. Customer portal
- Livewire 4: own tickets (`/portal`, newest activity first, filters All / Open / Resolved & Closed), thread view, new ticket, reply
- Customers may reply in any status: `waiting_customer` / `resolved` → `in_progress`, `closed` → `open` (via `TransitionTicketStatus`)
- New and claimed tickets inherit `customer.company_id`; customers have no UI to view or change their company
- Claim guest tickets to account safely: requires a logged-in verified `Customer` with matching email **plus** possession of `tracking_token` (clearing `tracking_token` to `null` on claim; never auto-linking unauthenticated guest submissions)
- Customer-owned tickets (`customer_id !== null`) have `tracking_token = null` and are never reachable via public guest tracking (`/tickets/track` lookup ignores them and `/tickets/track/{trackingToken}` returns `404`)
- Slices 5a–5d — plan: [`docs/superpowers/plans/2026-12-22-impl-5-customer-portal.md`](../superpowers/plans/2026-12-22-impl-5-customer-portal.md)

### 6. Company panel (Filament)
- **Filament v5** (`/admin`, `web` guard, `User implements FilamentUser` + `EnsureActiveStaffUser`, `users.is_active` offboarding flag)
- `TicketResource`: company-scoped queue (`ListTickets` with lifecycle/status/priority/company/assignee filters + quick *Assign to me*) and workflow `ViewTicket` (public reply with optional `TransitionTicketStatus`, internal notes, *Assign*, *Change status*, *Change priority*; no raw `EditTicket`)
- `CustomerResource`: read-only company-scoped directory for `Agent`; `Admin` assigns `customer.company_id` (`AssignCustomerCompany`, automatically clearing incompatible `tickets.assignee_id`)
- `CompanyResource` & `UserResource` (`Staff`): Admin-only CRUD, `SyncCompanyAgents` / `SyncAgentCompanies` (clearing orphaned `assignee_id` on detachment, demotion, or deactivation), self-protection, and message-safe `UserPolicy::delete`
- Slices 6a–6e — plan: [`docs/superpowers/plans/2026-12-23-impl-6-filament-panel.md`](../superpowers/plans/2026-12-23-impl-6-filament-panel.md)

### 7. Attachments, mail, events
- **7.1 Private attachments** — authenticated uploads in `/portal` (`CreateTicketForm`, `TicketThread`) and `/admin` (`TicketReplyForm` / `ViewTicket`, public replies & internal notes); stored on private `'local'` disk (`storage/app/private`) under UUID paths via `StoreMessageAttachments`; max 5 files / 10 MB per file (`AttachmentUploadRules`, `50-uploads.ini`); downloads served via `AttachmentDownloadController` (`AttachmentPolicy::download`, `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`); guest view shows public filenames only (no anonymous upload or bearer download URLs) — plan: [`docs/superpowers/plans/2026-12-28-impl-7-1-attachments.md`](../superpowers/plans/2026-12-28-impl-7-1-attachments.md)
- **7.2 Mail & `ticket_events`** — transactional `ticket_events` audit log (`TicketEventType` via `RecordTicketEvent`) across ticket creation, guest claims, replies, internal notes, status/priority changes, and assignments (including cascading scope unassignments), rendered as a staff-only **Activity** timeline on Filament `ViewTicket`; after-commit Domain Events (`ShouldDispatchAfterCommit`) + auto-discovered Listeners queueing `ShouldQueue` Markdown Mailables onto **Redis** (`make queue-work` → Mailpit) for ticket creation, public staff replies, standalone `Resolved`/`Closed` transitions, staff assignments, and customer replies (with dynamic guest/portal links and `sync`/`array` test coverage) — plan: [`docs/superpowers/plans/2026-12-29-impl-7-2-events-and-mail.md`](../superpowers/plans/2026-12-29-impl-7-2-events-and-mail.md)

### 8. Demo polish
- Idempotent multi-company `DatabaseSeeder` (`Acme Support` & `Globex Industries`, 3 active staff & 2 verified customer accounts, 5 action-driven tickets wrapped in `Event::fakeFor(...)` with populated `ticket_events` timelines, internal note, and deterministic claimable guest token `11111111-1111-4111-8111-111111111111`)
- Cross-boundary Pest E2E happy-path feature test (`EndToEndHelpdeskFlowTest`: guest submission → signed tracking → Filament assignment, internal note & reply → customer claim & private PDF attachment → staff download, resolution, `Activity` timeline & queued mail) + expanded `DatabaseSeederTest`
- Complete English `README.md` (surfaces, stack, Mermaid workflow diagram, quick start, demo accounts & claim walkthrough, `docs/screenshots/` placeholders + capture guide, architecture & Laravel mechanisms map, Makefile & QA reference)
- `make test` and `make qa` green — plan: [`docs/superpowers/plans/2026-12-30-impl-8-demo-polish.md`](../superpowers/plans/2026-12-30-impl-8-demo-polish.md)

**MVP done when** the happy path works end-to-end.

---

## C. Phase 2 (after B.8)

1. Horizon  
2. 2FA for agents/admins  
3. Socialite (e.g. GitHub) for customers  
4. Outbound webhooks  
5. Reverb  
6. Optional: Scout+Meilisearch, KB/FAQ, SLA, multi-company  

---

## D. Out of scope

RabbitMQ, Elasticsearch, Passport (OAuth2 server), Cashier, Octane, Inertia alongside Filament, full REST API CRUD in MVP.

**Auth map:** session web auth here; Socialite = phase 2; Passport = no.

---

## Stack summary

| Layer | Choice |
|-------|--------|
| Portal UI | Livewire 4 + Blade + Tailwind |
| Panel UI | Filament |
| Auth | Fortify/Breeze-lite + Filament panel auth |
| Queue/Cache | Redis |
| Local mail | Mailpit |
| Tests | Pest |
| Quality | Pint + Larastan + PHPMD + Make |

Compose/Make contract → planning item 3 (above). QA tooling → planning item 4 (above).

---

## E. Laravel mechanisms (showcase map)

Canonical detail: [`docs/superpowers/specs/2026-12-18-laravel-mechanisms-map-design.md`](../superpowers/specs/2026-12-18-laravel-mechanisms-map-design.md). No separate epic — absorb into Impl 2/3/7 and Phase 2.

| Bucket | Mechanisms |
|--------|------------|
| **MVP** | Container/providers (`app/Contracts` + `AppServiceProvider::register()` bindings for attachment storage & ticket event recording); Eloquent (no EAV, no Repository-for-everything); enum casts; eager load on lists/threads; `Model::preventLazyLoading()` in `local` + `testing`; query scopes (company, open/closed); Policies (+ light Gates); Form Requests for classic HTTP / Livewire `rules()`; status transition Action; Events + `ShouldQueue` mail; Jobs + Redis; `DB::transaction` in Actions; Artisan/Make as needed; simple cache OK |
| **Later** | Horizon; Scheduler (e.g. auto-close stale); `lockForUpdate` if assignment races; Pipeline if transition rules grow complex; API Resources only if a JSON API appears; cache tags when invalidation is real |
| **Skip** | Contextual Binding without two real implementations; EAV; Repository wrapping every model; interceptor-style Decorators “for show”; API Resources without an API; Horizon/Schedule/cache-tags only to pad a topics list |
