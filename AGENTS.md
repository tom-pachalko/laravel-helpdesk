# Agent guide — Laravel Helpdesk

Canonical plan: [`docs/plans/helpdesk.md`](docs/plans/helpdesk.md).

## Process (Superpowers)

Use [Superpowers](https://github.com/obra/superpowers) when available: brainstorm → write plan → execute (prefer inline executing-plans) → TDD → review → finish branch (no merge/PR/commit unless the user asks).

**Execution checkpoints:** When running a multi-task plan (inline `executing-plans` or subagent-driven), stop after each batch/slice/task, give a short summary of what changed and how it was verified, and **wait for explicit user OK** before starting the next batch. That pause is for the user to **review and (optionally) commit** that slice; the agent does not start the next batch until the user says so. Do not run the whole plan in one continuous pass unless the user explicitly asks to continue without pauses.

Cursor install: `/add-plugin superpowers` .

## Collaboration

- Small, incremental changes. Ask before large architectural shifts.
- Break work into small, logical tasks (plans and implementation). Prefer splitting a large step (e.g. “domain model”) into focused slices that each ship a testable unit.
- Explain important Laravel tradeoffs briefly in chat; keep committed docs product-focused.
- Chat: Polish is fine. Repo surface: English (rules, README, comments, Makefile help, commits). UI default: English.
- Do **not** run git commands (`init`, `add`, `commit`, `push`, etc.). The user owns all version control.
- Do **not** create git worktrees or extra project directory copies unless there is a clear justification **and** the user confirms first. Default: work in the current project root.

## CLI

- Agent **may** run Make / Artisan / Composer / tests.
- Always state **what** you run and **why** (short), e.g. `Running: make test — verify guest tracking`.
- Prefer Makefile wrappers: `make artisan`, `make composer`, `make php`, `make test`, `make test-coverage`, `make qa`.
- Ask before destructive/irreversible commands (`migrate:fresh`, volume wipes, force push) and before first `make up` on a fresh machine if not confirmed.

## Scope lock (MVP)

- Livewire portal + Filament panel; Redis cache/queue; Pest.
- Do **not** add without approval: Jetstream, Passport, RabbitMQ, Elasticsearch, Inertia, full Sanctum REST CRUD, Horizon/Reverb (phase 2).

## Cursor rules

See `.cursor/rules/` for always-on stack, Docker/Make, and collaboration details.
