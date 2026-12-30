# Service Container Contracts Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Extract `StoresMessageAttachments` and `RecordsTicketEvents` contracts into `app/Contracts/`, bind them to `StoreMessageAttachments` and `RecordTicketEvent` in `AppServiceProvider::register()`, and inject those contracts across all 11 consuming Actions with container test-double coverage.

**Architecture:** Define pure interfaces `App\Contracts\Attachments\StoresMessageAttachments` and `App\Contracts\Tickets\RecordsTicketEvents` (with zero imports of concrete Action classes), implement them on `StoreMessageAttachments` and `RecordTicketEvent`, and register both bindings explicitly in `AppServiceProvider::register()` via `$this->app->bind(...)`. Consuming Actions depend strictly on the contracts via constructor DI while keeping runtime behavior unchanged.

**Tech Stack:** Laravel 13 (`^13.17`), PHP 8.5-fpm (Docker Compose), Pest 5, Laravel Pint, Larastan (level 5), PHPMD (`make qa`, `make test`).

**Spec:** [`docs/superpowers/specs/2026-12-29-service-container-contracts-design.md`](../specs/2026-12-29-service-container-contracts-design.md)

## Global Constraints

- Framework & runtime: Laravel 13 (`^13.17`) on PHP 8.5-fpm via Makefile wrappers (`make test`, `make qa`, `make artisan cmd="..."`).
- Agent does **not** run git commands (`init`, `add`, `commit`, `push`, etc.); user owns all version control.
- Contracts in `app/Contracts/` must not import concrete `App\Actions\*` classes (preserve strict Dependency Inversion).
- Register bindings explicitly via `$this->app->bind(...)` inside `App\Providers\AppServiceProvider::register()`.
- Keep runtime behavior of attachment storage and `ticket_events` audit logging 100% unchanged and keep `make qa` (Pint, Larastan level 5, PHPMD with fresh AST) green.
- Repo surface (code, comments, docs) is English.

## Review Focus

1. **Pure Dependency Inversion on Contracts & Consuming Actions:** Neither `StoresMessageAttachments` nor `RecordsTicketEvents` imports `App\Actions\*`, and all 11 consuming Actions type-hint the contracts rather than concrete `StoreMessageAttachments` / `RecordTicketEvent` classes in their constructors (pinned in Task 1).
2. **Fresh-instance transient binding (`bind` vs accidental stateful singleton):** Resolving `app(StoresMessageAttachments::class)` and `app(RecordsTicketEvents::class)` returns instances of `StoreMessageAttachments` and `RecordTicketEvent` respectively, and `$this->app->instance(...)` test doubles cleanly intercept calls when resolving consuming Actions from the container (pinned in Task 1).
3. **PHPMD & PHPStan level 5 exact signature parity:** Generic PHPDoc annotations (`@param array<int|string, mixed> $files`, `@return list<Attachment>`, `@param array<string, mixed> $payload`) match between each contract and its concrete implementation so Larastan level 5 and PHPMD report zero covariance/coupling issues (pinned in Task 1).

## File Map

| Path | Responsibility |
|------|----------------|
| `app/Contracts/Attachments/StoresMessageAttachments.php` | Pure contract for storing uploaded files for a `Message` and returning `list<Attachment>` |
| `app/Contracts/Tickets/RecordsTicketEvents.php` | Pure contract for recording a `TicketEvent` row for a `Ticket` |
| `app/Actions/Attachments/StoreMessageAttachments.php` | Implement `StoresMessageAttachments` |
| `app/Actions/Tickets/RecordTicketEvent.php` | Implement `RecordsTicketEvents` |
| `app/Providers/AppServiceProvider.php` | Bind both contracts to their concrete implementations in `register()` |
| `app/Actions/Tickets/{CreateGuestTicket,CreateCustomerTicket,ClaimGuestTicket,TransitionTicketStatus,AddCustomerReply,AddStaffMessage,UpdateTicketPriority,AssignTicket}.php` | Constructor-inject `RecordsTicketEvents` (and `StoresMessageAttachments` where attachments are stored) |
| `app/Actions/Customers/AssignCustomerCompany.php`, `app/Actions/Staff/{SyncAgentCompanies,SyncCompanyAgents}.php` | Constructor-inject `RecordsTicketEvents` |
| `tests/Feature/Providers/ServiceContainerBindingsTest.php` | Verify container bindings, constructor contract types via reflection, and `$this->app->instance(...)` test-double substitution |
| `docs/plans/helpdesk.md` | Note `app/Contracts` + `AppServiceProvider::register()` bindings in § E |

---

### Task 1: Extract `StoresMessageAttachments` & `RecordsTicketEvents` contracts, bind in `AppServiceProvider::register()`, and update Action constructors

**Files:**
- Create: `app/Contracts/Attachments/StoresMessageAttachments.php`
- Create: `app/Contracts/Tickets/RecordsTicketEvents.php`
- Modify: `app/Actions/Attachments/StoreMessageAttachments.php`
- Modify: `app/Actions/Tickets/RecordTicketEvent.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Modify: `app/Actions/Tickets/CreateGuestTicket.php`
- Modify: `app/Actions/Tickets/CreateCustomerTicket.php`
- Modify: `app/Actions/Tickets/ClaimGuestTicket.php`
- Modify: `app/Actions/Tickets/TransitionTicketStatus.php`
- Modify: `app/Actions/Tickets/AddCustomerReply.php`
- Modify: `app/Actions/Tickets/AddStaffMessage.php`
- Modify: `app/Actions/Tickets/UpdateTicketPriority.php`
- Modify: `app/Actions/Tickets/AssignTicket.php`
- Modify: `app/Actions/Customers/AssignCustomerCompany.php`
- Modify: `app/Actions/Staff/SyncAgentCompanies.php`
- Modify: `app/Actions/Staff/SyncCompanyAgents.php`
- Modify: `docs/plans/helpdesk.md`
- Create: `tests/Feature/Providers/ServiceContainerBindingsTest.php`

**Interfaces:**
- Produces:
  - `App\Contracts\Attachments\StoresMessageAttachments::execute(Message $message, array $files): array`
  - `App\Contracts\Tickets\RecordsTicketEvents::execute(Ticket $ticket, TicketEventType $type, User|Customer|null $actor = null, array $payload = []): TicketEvent`

- [x] **Step 1: Write the failing container binding & DI test in `tests/Feature/Providers/ServiceContainerBindingsTest.php`**

```php
<?php

use App\Actions\Attachments\StoreMessageAttachments;
use App\Actions\Customers\AssignCustomerCompany;
use App\Actions\Staff\SyncAgentCompanies;
use App\Actions\Staff\SyncCompanyAgents;
use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\AddStaffMessage;
use App\Actions\Tickets\AssignTicket;
use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Actions\Tickets\CreateGuestTicket;
use App\Actions\Tickets\RecordTicketEvent;
use App\Actions\Tickets\TransitionTicketStatus;
use App\Actions\Tickets\UpdateTicketPriority;
use App\Contracts\Attachments\StoresMessageAttachments;
use App\Contracts\Tickets\RecordsTicketEvents;
use App\Enums\TicketEventType;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

it('binds StoresMessageAttachments and RecordsTicketEvents in AppServiceProvider and type-hints contracts across consuming Actions', function () {
    expect(app(StoresMessageAttachments::class))->toBeInstanceOf(StoreMessageAttachments::class)
        ->and(app(RecordsTicketEvents::class))->toBeInstanceOf(RecordTicketEvent::class);

    $attachmentConsumers = [
        CreateCustomerTicket::class,
        AddCustomerReply::class,
        AddStaffMessage::class,
    ];

    foreach ($attachmentConsumers as $actionClass) {
        $paramTypes = array_map(
            static fn (ReflectionParameter $param): string => (string) $param->getType(),
            (new ReflectionClass($actionClass))->getConstructor()?->getParameters() ?? [],
        );

        expect($paramTypes)->toContain(StoresMessageAttachments::class)
            ->not->toContain(StoreMessageAttachments::class);
    }

    $eventConsumers = [
        CreateGuestTicket::class,
        CreateCustomerTicket::class,
        ClaimGuestTicket::class,
        TransitionTicketStatus::class,
        AddCustomerReply::class,
        AddStaffMessage::class,
        UpdateTicketPriority::class,
        AssignTicket::class,
        AssignCustomerCompany::class,
        SyncAgentCompanies::class,
        SyncCompanyAgents::class,
    ];

    foreach ($eventConsumers as $actionClass) {
        $paramTypes = array_map(
            static fn (ReflectionParameter $param): string => (string) $param->getType(),
            (new ReflectionClass($actionClass))->getConstructor()?->getParameters() ?? [],
        );

        expect($paramTypes)->toContain(RecordsTicketEvents::class)
            ->not->toContain(RecordTicketEvent::class);
    }
});

it('allows swapping StoresMessageAttachments and RecordsTicketEvents via the container when executing Actions', function () {
    $recordedCalls = [];
    $storedCalls = 0;

    $fakeStore = new class($storedCalls) implements StoresMessageAttachments
    {
        public function __construct(private int &$calls) {}

        public function execute(Message $message, array $files): array
        {
            $this->calls++;

            return [];
        }
    };

    $fakeRecorder = new class($recordedCalls) implements RecordsTicketEvents
    {
        /**
         * @param  list<TicketEventType>  $calls
         */
        public function __construct(private array &$calls) {}

        public function execute(
            Ticket $ticket,
            TicketEventType $type,
            User|Customer|null $actor = null,
            array $payload = [],
        ): TicketEvent {
            $this->calls[] = $type;

            return new TicketEvent([
                'ticket_id' => $ticket->id,
                'user_id' => $actor instanceof User ? $actor->id : null,
                'type' => $type,
                'payload' => $payload,
            ]);
        }
    };

    app()->instance(StoresMessageAttachments::class, $fakeStore);
    app()->instance(RecordsTicketEvents::class, $fakeRecorder);

    $customer = Customer::factory()->create();
    $ticket = app(CreateCustomerTicket::class)->execute($customer, 'DI swap check', 'Testing fake bindings');

    expect($ticket->exists)->toBeTrue()
        ->and($storedCalls)->toBe(1)
        ->and($recordedCalls)->toBe([TicketEventType::Created])
        ->and(TicketEvent::query()->count())->toBe(0);
});
```

- [x] **Step 2: Run the targeted container test to verify RED**

Run: `make artisan cmd="test tests/Feature/Providers/ServiceContainerBindingsTest.php"`
Expected: FAIL (`Target [App\Contracts\Attachments\StoresMessageAttachments] is not instantiable` / interface not found).

- [x] **Step 3: Implement the two contracts, `AppServiceProvider::register()` bindings, Action constructor updates, and `docs/plans/helpdesk.md` § E sync**

- Create `app/Contracts/Attachments/StoresMessageAttachments.php` and add `implements StoresMessageAttachments` to `App\Actions\Attachments\StoreMessageAttachments`.
- Create `app/Contracts/Tickets/RecordsTicketEvents.php` and add `implements RecordsTicketEvents` to `App\Actions\Tickets\RecordTicketEvent`.
- In `app/Providers/AppServiceProvider.php`, bind both contracts inside `register()` via `$this->app->bind(...)`.
- Update the constructors of the 11 consuming Actions listed in **Files** to type-hint `StoresMessageAttachments` and/or `RecordsTicketEvents`.
- Update `docs/plans/helpdesk.md` § E (*MVP* mechanisms row) to note `app/Contracts` + `AppServiceProvider::register()` bindings.

- [x] **Step 4: Run full test suite and quality gate**

Run: `make test && make qa`
Expected: PASS (101 passed tests; Pint, Larastan level 5, and PHPMD exit 0).

- [x] **Step 5: Checkpoint — run Senior Code Reviewer pass and present summary for user review & commit**

Run Senior Code Reviewer subagent on the DI refactor and present summary for user review.
