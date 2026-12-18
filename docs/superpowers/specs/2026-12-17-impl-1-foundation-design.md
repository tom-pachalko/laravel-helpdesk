# Impl 1 — Project foundation (design)

Date: 2026-12-17  
Status: approved — implemented (Impl 1 foundation)  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § B.1

## Goal

Deliver a runnable Laravel application foundation: custom Docker Compose + Makefile, Vite/Tailwind-ready app, Redis cache/queue, QA tooling (Pest, Pint, Larastan level 5, PHPMD, coverage via PCOV), and GitHub Actions CI mirroring local `make qa` + tests. No domain model, auth, Livewire portal, or Filament yet.

## Constraints (agreed)

- Two-phase delivery: **Docker/Make first**, then Laravel.
- User may copy a known-good Compose/Make/`docker/` tree into the repo root before Phase A adaptation.
- First **`make up` only after Laravel exists in the repo root**; agent asks before that and before destructive ops.
- Agent **does not** run git (`init`, `commit`, `push`, etc.); the user owns version control. Add this to `AGENTS.md` and `.cursor/rules/collaboration.mdc` when implementation starts.
- One Compose stack at a time on host ports `80`, `3306`, `8081`, `8025`.
- Do not name other personal projects in committed docs/rules/README.

## Phase A — Docker / Make

### Responsibility split

1. User copies Compose, Makefile, and `docker/` into the project root (optional but preferred).
2. Agent adapts files to this project’s contract (below).
3. No `make up` in Phase A.
4. Preserve existing `docs/`, `.cursor/`, `AGENTS.md` if a copy would overwrite them.

### Target stack

| Service | Notes |
|---------|--------|
| nginx | Port 80; `server_name` / app URL `http://laravel-helpdesk.localhost` |
| php-fpm | PHP 8.5, uid 1000, wait for MySQL health; **phpredis**, **PCOV**; Xdebug installed, off by default |
| mysql | MySQL 9; in-network host `mysql`; host publish `3306:3306` for DBeaver |
| redis | Cache + queue; in-network only |
| mailpit | SMTP `mailpit:1025`; UI `localhost:8025` |
| adminer | `localhost:8081` |

Naming: containers, network, and volumes use a `helpdesk-*` prefix. DB defaults use a helpdesk-oriented database name.

### Files

| Path | Role |
|------|------|
| `docker-compose.yml` | Full stack including Redis |
| `docker/php/` | Dockerfile + PHP conf (Xdebug mode off by default) |
| `docker/nginx/` | vhost for `laravel-helpdesk.localhost` |
| `Makefile` | Targets listed below |

### Make targets (must exist by end of Phase A)

`up` / `down`, `xdebug-on` / `xdebug-off`, `frontend`, `pint` / `pint-fix`, `phpstan`, `phpmd`, `qa`, `test`, `test-coverage`, `queue-work`, `artisan`, `composer`, `php`.

`make qa` = Pint `--test` + PHPStan + PHPMD.  
`make test-coverage` = Pest HTML coverage via PCOV (no coverage % gate).

### Phase A adaptation checklist (after user copy)

- Add Redis service if missing; ensure PHP image has phpredis and PCOV.
- Rename container/network/volume prefixes to `helpdesk-*`.
- Point nginx and documented URL at `laravel-helpdesk.localhost`.
- Align Makefile with the target list above (add `test-coverage` if missing).
- Keep Adminer on `8081` and Mailpit UI on `8025`.

### Phase A DoD

- Compose + `docker/` + Makefile match the contract above.
- No `make up`, no agent-driven git.
- Git ownership rule recorded in agent collaboration docs.

## Phase B — Laravel + QA

### Scaffold approach

1. `composer create-project` into a **temporary directory** (root is not empty: docs, rules, Docker).
2. Move/merge application files into the repo root without destroying `docs/`, `.cursor/`, `AGENTS.md`, or Docker/Make.
3. Init git is **out of scope for the agent**; user decides when to commit.

### App configuration (Impl 1)

- `APP_URL=http://laravel-helpdesk.localhost`
- `DB_HOST=mysql` (credentials aligned with Compose)
- `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `REDIS_HOST=redis`
- Mail: Mailpit (`mailpit`, port `1025`)
- Logging: `stack` / `daily` (and stderr in container if applicable)
- Ship `.env.example`; local `.env` is not committed

### QA packages

Install and wire: Pest (+ Laravel plugin), Pint, Larastan (PHPStan level **5**), PHPMD (+ ruleset). Verify `make test`, `make qa`, and `make test-coverage` after the stack is up.

### Phase B DoD (Impl 1 complete)

- Laravel app in repo root; Docker/Make intact.
- User approved first `make up`; stack healthy.
- Smoke: HTTP response at `http://laravel-helpdesk.localhost`.
- QA Make targets succeed (or failures are fixed, not silenced).
- Redis used for cache and queue in `.env.example`.
- GitHub Actions CI green on `main` / PRs (Pint, PHPStan, PHPMD, Pest) aligned with Makefile.
- User performs any git operations they want.

## CI (GitHub Actions)

- Workflow path: `.github/workflows/ci.yml` (user may drop a baseline; agent adapts).
- On `push`/`pull_request` to `main`: setup PHP 8.5, `composer install`, `pint --test`, PHPStan, PHPMD, `php artisan test` (Pest).
- Align step commands with Makefile (`make qa` / `make test` equivalents).
- Test env on CI uses SQLite (or array drivers) as needed so Redis is not required in Actions runners; local Docker still uses Redis.
- No coverage gate in CI for MVP.

## Out of scope (later impl steps)

Domain migrations/models, auth/roles, guest/customer Livewire portals, Filament panel, attachments/mail domain events, coverage thresholds, Horizon/Reverb.

## Risks

| Risk | Mitigation |
|------|------------|
| Host port conflict | One stack at a time; stop other Compose projects on the same ports |
| Copy overwrites project docs/rules | Do not overwrite; restore from VCS/backup if needed |
| Non-empty root vs `create-project` | Temp directory + merge (approach C) |
| Copied PHP image lacks redis/PCOV | Add extensions in Dockerfile during Phase A adaptation |
| Premature `make up` | Hard rule: only after Laravel is in root, and only with user OK |

## Checkpoints

1. User drops Docker/Make → agent adapts → **pause** (Phase A review).
2. Phase B scaffold + config → **pause** before `make up`.
3. `make up` + QA verification → user handles git.

## Testing (Impl 1)

- Prefer Makefile wrappers inside the PHP container.
- Minimum: default Pest suite green; `make qa` green; optional HTML coverage via `make test-coverage` (no % gate).
- Feature tests for helpdesk domain come in later impl steps; Impl 1 may only need the scaffold’s default/smoke tests plus tooling sanity.
