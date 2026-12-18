# Impl 2 — Domain model — design

Date: 2026-12-18  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md)  
Related: [`2026-12-18-laravel-mechanisms-map-design.md`](./2026-12-18-laravel-mechanisms-map-design.md)

## Goal

Define and implement the helpdesk domain persistence layer and status workflow Action, split into small slices (2a–2e), so later auth, portals, and Filament can build on a stable schema.

## Constraints

- Livewire portal + Filament panel; no full REST API / Passport in MVP.
- Eloquent only — no EAV, no Repository-for-everything.
- **Separate authenticatable identities:** customers ≠ staff (`users`). Never share one login table for both.
- Policies / portal / Filament UI / attachment upload-download / mail / writing `ticket_events` rows are **out of Impl 2**.
- Agent does not run git; user commits.
- Prefer small logical slices with tests per slice.

## Scope boundary

### In (Impl 2)

- Migrations, models, relations, backed enums + casts
- Query scopes (including staff ticket visibility helper/scope)
- `Model::preventLazyLoading()` in `local` + `testing`
- Factories + demo seeder (one company, staff, customers, sample tickets)
- **Status Transition Action** with allow-list + `DB::transaction`
- Schema for `ticket_events` (no writers yet)
- Guest/tracking **columns** on tickets (no portal generate/track logic)

### Out (later)

| Concern | Lands in |
|---------|----------|
| Dual guards, Fortify/Filament auth UI | Impl 3 |
| Policies / Gates enforcement | Impl 3 |
| Guest Livewire submit + signed tracking flows | Impl 4 |
| Customer portal | Impl 5 |
| Filament resources calling the Action | Impl 6 |
| Attachment upload/download, mail, `ShouldQueue`, **insert** `ticket_events` | Impl 7 |

## Identity model

### Staff — `users`

- Standard Laravel auth fields + `role` enum: **`agent` | `admin`** only.
- Pivot `company_user` (`company_id`, `user_id`, unique pair): which companies an agent serves.
- Filament / panel guard uses this model exclusively.
- `Ticket.assignee_id` → `users.id`.

### Customers — `customers`

- Separate `Authenticatable` + dedicated guard (wired in Impl 3).
- Fields: name, email, password, timestamps; **no** role column.
- Optional `company_id` (nullable) — customer may or may not belong to a company.
- Portal auth only; cannot appear in staff `users` table.

## Company and ticket visibility

- `companies`: at least `name` + timestamps. MVP seeder: one company (more allowed by schema).
- `tickets.company_id` **nullable**:
  - set → company queue
  - null → company-less / general queue
- Visibility contract (scopes in Impl 2; Policies enforce in Impl 3):

| Actor | Sees |
|-------|------|
| Admin | All tickets |
| Agent | Tickets whose `company_id` is in the agent’s `company_user` set **OR** `company_id` is null |
| Customer | Own tickets (`customer_id`); guests via tracking token (Impl 4) |

- `assignee_id` works for both company and company-less tickets; no extra “unassigned org” entity in MVP.

## Core schema

### Enums (backed string)

- `Role`: `agent` | `admin`
- `TicketStatus`: `open` | `in_progress` | `waiting_customer` | `resolved` | `closed`
- `TicketPriority`: `low` | `medium` | `high`

### Ticket

- `company_id` nullable
- `customer_id` nullable (linked account)
- `assignee_id` nullable (staff user)
- `subject`, `status`, `priority`
- `requester_name`, `requester_email`
- `tracking_token` unique (filled by factories/seeder; portal logic later)
- Relations: company, customer, assignee, messages, attachments, events
- Scopes: e.g. open/closed, `visibleTo(User $staff)` matching the table above

### Message

- `ticket_id`
- `customer_id` nullable, `user_id` nullable (staff)
- `body`, `is_internal` bool (internal notes; UI/Policies hide from customers later)
- Human messages: exactly one of customer/staff set (enforced when create-message Action exists; columns + relations in Impl 2)

### Attachment

- `ticket_id` (required); `message_id` nullable
- `disk`, `path`, `original_name`, `mime`, `size`
- No polymorphic morph map; upload/download in Impl 7

### TicketEvent (schema only)

- `ticket_id`, `user_id` nullable (staff actor), `type` string, `payload` json nullable, timestamps
- No domain writers in Impl 2

## Status Transition Action

- Single Action/service; allow-list (not a state-machine package).
- Suggested transitions:
  - `open` → `in_progress` | `closed`
  - `in_progress` → `waiting_customer` | `resolved` | `closed`
  - `waiting_customer` → `in_progress` | `resolved` | `closed`
  - `resolved` → `closed` | `in_progress`
  - `closed` → `open` (**reopen**)
- Illegal transition → domain exception (e.g. `InvalidTicketStatusTransition`).
- Wrap status update in `DB::transaction`.
- Do **not** insert `ticket_events` here yet (Impl 7).

## Implementation slices

| Slice | Deliverable |
|-------|-------------|
| **2a** | `companies`, `company_user`, `Role`, staff `User` updates, `customers` + factories |
| **2b** | `tickets` + status/priority enums, guest/tracking columns, scopes, `preventLazyLoading` |
| **2c** | `messages` |
| **2d** | `attachments` |
| **2e** | `ticket_events` table, Status Transition Action + tests, demo seeder |

Each slice: migration(s) + model(s) + factory + focused Pest tests; DoD = tests green for that slice.

## Testing

- TDD for status transitions and visibility scopes.
- With `preventLazyLoading` in `testing`, careless N+1 fails tests — intended.
- Seeder smoke: one company, agents (company-scoped), admin, customer(s), sample tickets (with and without company).

## Plan doc follow-up

After this spec is approved and/or Impl 2 plan is written, update `docs/plans/helpdesk.md` § B.2 (and auth notes in B.3) to reflect:

- Separate `customers` vs staff `users`
- Nullable ticket `company_id` + visibility rules
- Slices 2a–2e
- Status Action + reopen in Impl 2; Policies remain Impl 3

## Non-goals

- Merging customer and staff into one `users` table
- Writing ticket event rows or sending mail
- Filament/Livewire UI
- Horizon, Schedule, `lockForUpdate`, API Resources

## Out of scope for this design

Implementing the slices (that is the implementation plan / execution). Auth guard wiring beyond the model contract.
