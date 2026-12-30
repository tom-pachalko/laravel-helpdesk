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
