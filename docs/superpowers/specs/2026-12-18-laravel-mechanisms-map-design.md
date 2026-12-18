# Laravel mechanisms map (helpdesk) — design

Date: 2026-12-18  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md)

## Goal

Inventory Laravel mechanisms relevant to this helpdesk (DI/container, cross-cutting hooks, persistence patterns, ACL, scheduling, async) and decide for each: **MVP**, **later**, or **skip** — optimized for a Laravel showcase without overcomplicating the product.

## Constraints

- Product remains Livewire portal + Filament panel; **no** full REST API CRUD / Passport in MVP.
- YAGNI on architecture theater: no forced Repository layer, no EAV, no Contextual Binding “for show”.
- Showcase = mechanisms used on the **real happy path**, not isolated demo modules.
- Split large impl steps into small logical slices (existing collaboration rule).
- Do not frame committed docs as portfolio marketing; keep product/engineering language.
- Agent does not run git; user commits.

## Approach

Single design artifact (this spec) plus a short appendix in `docs/plans/helpdesk.md` after approval. Three buckets: MVP / later / skip.

## Mechanism matrix

| Theme | Already in plan? | Decision |
|-------|------------------|----------|
| Service container + Service Providers (`register` / `boot`) | Implicit (Laravel app) | **MVP** — use App (and feature) providers as needed; no extra framework |
| Contextual Binding (`when` / `needs` / `give`) | No | **Skip** unless a concrete dual-implementation appears |
| Decorator / Pipeline (vs interceptor-style plugins) | Status via dedicated Action | **MVP:** Action/service for status transitions. **Later:** Pipeline only if transition rules grow complex |
| Events & Listeners + `ShouldQueue` | Impl 7 (mail, events) | **MVP** — queued mail listeners; domain `ticket_events` table |
| Jobs + Redis queues | Impl 1/7 (`QUEUE_CONNECTION=redis`, `queue-work`) | **MVP** |
| Horizon | Phase 2 | **Later** — ops showcase, not required for happy path |
| Eloquent Active Record (vs EAV / Repository) | Explicit convention | **MVP** — Eloquent; no EAV; no Repository-for-everything |
| Eager loading (`with`, `loadMissing`) | Implied | **MVP** — required on ticket lists/threads |
| `Model::preventLazyLoading()` | No | **MVP** — enable in `local` + `testing` (cheap N+1 guard) |
| Query Scopes | No | **MVP** — e.g. company scope, open/closed ticket scopes |
| Custom Casts + PHP Enums | Enums for status/priority/role | **MVP** — backed enums + casts; custom Cast classes only when needed |
| `DB::transaction` + `lockForUpdate` | Not explicit | **MVP:** transactions inside status/assignment Actions. **Later:** `lockForUpdate` if concurrent assignment races appear |
| Form Requests | Thin HTTP; Form Request or Livewire rules | **MVP** — Form Requests for classic HTTP; Livewire components keep native `rules()` (do not wrap Livewire in fake Form Requests) |
| Eloquent API Resources | Full REST out of MVP | **Skip MVP** — **Later** only if a JSON API is introduced |
| Gates + Policies | Impl 3 Policies | **MVP** — Policies for Ticket/Attachment (and company scope); Gates only for simple flags |
| Artisan commands | Makefile wraps artisan | **MVP light** — prefer `make` + seeders; add custom commands only for real ops/demo needs |
| Scheduler (`routes/console.php`) | No | **Later** — e.g. auto-close stale tickets |
| Cache (`Cache::remember`) + tags | Redis `CACHE_STORE` | **MVP light** — simple cache OK. **Later / skip tags** until invalidation story is real |

## Where it lands in implementation

| Mechanism | Impl slice |
|-----------|------------|
| Eloquent, enum casts, scopes, eager load | Impl 2 (split into small domain slices) |
| `preventLazyLoading` in local/testing | Impl 2 (or first domain Feature test bootstrap) |
| Policies (+ light Gates) | Impl 3 |
| Validation (Form Request / Livewire rules) | Impl 4–5 |
| Status transition Action | Shared from workflow; used by Filament (Impl 6) and portals |
| Events, `ShouldQueue` mail, jobs, `ticket_events` | Impl 7 |
| Horizon, Schedule, row locks for races, cache tags, API Resources | Phase 2 or skip per matrix |

## Explicit non-goals (overreach)

- EAV for tickets/attributes  
- Repository layer wrapping every Eloquent model “because enterprise”  
- Plugin/interceptor emulation via widespread Decorators  
- Contextual Binding without two real implementations  
- API Resources without an API  
- Horizon/Schedule/cache-tags only to pad a topics list  

## Deliverables after this spec is approved

1. Keep this file as the canonical mechanisms map.  
2. Add a short “Laravel mechanisms” appendix to `docs/plans/helpdesk.md` linking here and listing MVP extras (`preventLazyLoading`, scopes, eager load, ShouldQueue) vs later (Horizon, Schedule, lockForUpdate, …) vs skip.  
3. No separate implementation epic; absorb into Impl 2/3/7 and Phase 2 brainstorms.

## Testing implications

- Feature tests should exercise Policies, queued mail (`ShouldQueue` + `Mail::fake` / `Queue::fake`), and eager-loaded relations.  
- With `preventLazyLoading` in testing, N+1 becomes failing tests — desirable.  
- No requirement for API Resource tests in MVP.

## Out of scope for this design

Implementing domain models, wiring Horizon, or rewriting Impl 1. Code lands in later impl steps per the table above.
