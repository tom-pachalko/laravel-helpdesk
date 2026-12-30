# Service Container Contracts (`StoresMessageAttachments` & `RecordsTicketEvents`) — design

Date: 2026-12-29  
Status: approved  
Canonical plan: [`docs/plans/helpdesk.md`](../../plans/helpdesk.md) § E (Laravel mechanisms showcase)  
Related: [`2026-12-18-laravel-mechanisms-map-design.md`](./2026-12-18-laravel-mechanisms-map-design.md), [`2026-12-28-impl-7-1-attachments-design.md`](./2026-12-28-impl-7-1-attachments-design.md), [`2026-12-29-impl-7-2-events-and-mail-design.md`](./2026-12-29-impl-7-2-events-and-mail-design.md)

## Intent and Why

Demonstrate idiomatic Laravel Service Container interface bindings (`app/Contracts/` + `AppServiceProvider::register()` + constructor Dependency Injection) at two genuine side-effect boundaries — private file storage and cross-cutting ticket audit logging — without introducing artificial `Repository` wrappers around Eloquent models or `1:1` interfaces on single-purpose domain Actions.

## Goals, Non-Goals, and Anti-Goals

- **Goals:**
  - Extract `App\Contracts\Attachments\StoresMessageAttachments` implemented by `App\Actions\Attachments\StoreMessageAttachments`.
  - Extract `App\Contracts\Tickets\RecordsTicketEvents` implemented by `App\Actions\Tickets\RecordTicketEvent`.
  - Bind both contracts in `App\Providers\AppServiceProvider::register()` via `$this->app->bind(...)`.
  - Type-hint the contracts in all consuming Action constructors (`CreateCustomerTicket`, `AddCustomerReply`, `AddStaffMessage`, `CreateGuestTicket`, `ClaimGuestTicket`, `TransitionTicketStatus`, `UpdateTicketPriority`, `AssignTicket`, `AssignCustomerCompany`, `SyncAgentCompanies`, `SyncCompanyAgents`) and verify resolution + container test-double swapping in Pest.
- **Non-Goals:** Adding alternate runtime drivers (e.g. S3 or external audit sink), contextual `when/needs/give` bindings, or interfaces for one-off workflow Actions.
- **Anti-Goals:** Changing runtime behavior of attachments or `ticket_events`, or coupling contract interfaces to their concrete action classes.

## Constraints

- Laravel 13 (`^13.17`), PHP 8.5-fpm; zero new dependencies; full `make test && make qa` (Pint, Larastan level 5, PHPMD) green; English repo surface; no `git` commands run by the agent.

## Approaches Considered

1. **Approach 1 (Selected): Explicit bindings in `AppServiceProvider::register()` + pure interfaces in `app/Contracts/`** — keeps DIP intact (contracts do not import concrete implementations) and showcases `ServiceProvider::register()` directly alongside `boot()`.
2. **Approach 2: PHP 8 `#[Bind(...)]` container attribute on each interface** — zero provider code in Laravel 13, but forces each contract file to import its default concrete implementation and hides container wiring from `AppServiceProvider`.

## Detailed Design

- **`App\Contracts\Attachments\StoresMessageAttachments`:**
  - `/** @param array<int|string, mixed> $files @return list<Attachment> */ public function execute(Message $message, array $files): array;`
  - Implemented by `App\Actions\Attachments\StoreMessageAttachments`; injected into `CreateCustomerTicket`, `AddCustomerReply`, and `AddStaffMessage`.
- **`App\Contracts\Tickets\RecordsTicketEvents`:**
  - `/** @param array<string, mixed> $payload */ public function execute(Ticket $ticket, TicketEventType $type, User|Customer|null $actor = null, array $payload = []): TicketEvent;`
  - Implemented by `App\Actions\Tickets\RecordTicketEvent`; injected into `CreateGuestTicket`, `CreateCustomerTicket`, `ClaimGuestTicket`, `TransitionTicketStatus`, `AddCustomerReply`, `AddStaffMessage`, `UpdateTicketPriority`, `AssignTicket`, `AssignCustomerCompany`, `SyncAgentCompanies`, and `SyncCompanyAgents`.
- **`App\Providers\AppServiceProvider::register()`:**
  - `$this->app->bind(StoresMessageAttachments::class, StoreMessageAttachments::class);`
  - `$this->app->bind(RecordsTicketEvents::class, RecordTicketEvent::class);`
- **What is left to the builder:** Exact Pest container test structure (`tests/Feature/Providers/ServiceContainerBindingsTest.php`) verifying both default resolution (`app(Contract::class)`) and swapping an in-memory fake via `$this->app->instance(Contract::class, ...)` when executing a consuming Action, plus brief note sync in `docs/plans/helpdesk.md` § E.
