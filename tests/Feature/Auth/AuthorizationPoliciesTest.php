<?php

use App\Models\Attachment;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('allows admin full ticket, internal note, attachment, and manage-staff access', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->create();
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $internal = Message::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $admin->id, 'is_internal' => true]);
    $attachment = Attachment::factory()->create(['ticket_id' => $ticket->id, 'message_id' => $internal->id]);

    expect($admin->can('viewAny', Ticket::class))->toBeTrue()
        ->and($admin->can('create', Ticket::class))->toBeTrue()
        ->and($admin->can('view', $ticket))->toBeTrue()
        ->and($admin->can('reply', $ticket))->toBeTrue()
        ->and($admin->can('addInternalNote', $ticket))->toBeTrue()
        ->and($admin->can('transitionStatus', $ticket))->toBeTrue()
        ->and($admin->can('assign', $ticket))->toBeTrue()
        ->and($admin->can('updatePriority', $ticket))->toBeTrue()
        ->and($admin->can('view', $internal))->toBeTrue()
        ->and($admin->can('view', $attachment))->toBeTrue()
        ->and($admin->can('download', $attachment))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('manage-staff'))->toBeTrue();
});

it('scopes agent access to assigned companies and company-less tickets with or without eager loading and denies manage-staff', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $agent->companies()->attach($companyA);

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);
    $ownCompanyTicket = Ticket::factory()->create(['customer_id' => $customerA->id]);
    $otherCompanyTicket = Ticket::factory()->create(['customer_id' => $customerB->id]);
    $generalTicket = Ticket::factory()->create(['customer_id' => null]);

    $freshAgent = User::query()->findOrFail($agent->id);
    $loadedAgent = User::query()->with('companies')->findOrFail($agent->id);

    expect($freshAgent->can('view', $ownCompanyTicket))->toBeTrue()
        ->and($freshAgent->can('transitionStatus', $ownCompanyTicket))->toBeTrue()
        ->and($freshAgent->can('view', $generalTicket))->toBeTrue()
        ->and($freshAgent->can('addInternalNote', $generalTicket))->toBeTrue()
        ->and($freshAgent->can('view', $otherCompanyTicket))->toBeFalse()
        ->and($freshAgent->can('reply', $otherCompanyTicket))->toBeFalse()
        ->and($freshAgent->can('transitionStatus', $otherCompanyTicket))->toBeFalse()
        ->and($loadedAgent->can('view', $ownCompanyTicket))->toBeTrue()
        ->and($loadedAgent->can('view', $otherCompanyTicket))->toBeFalse()
        ->and(Gate::forUser($freshAgent)->allows('manage-staff'))->toBeFalse();
});

it('restricts verified customer to own tickets, hides internal messages/attachments, and blocks staff actions', function () {
    $customer = Customer::factory()->create();
    $otherCustomer = Customer::factory()->create();
    $unverified = Customer::factory()->unverified()->create();

    $ownTicket = Ticket::factory()->create(['customer_id' => $customer->id]);
    $otherTicket = Ticket::factory()->create(['customer_id' => $otherCustomer->id]);
    $guestTicket = Ticket::factory()->create(['customer_id' => null]);
    $unverifiedTicket = Ticket::factory()->create(['customer_id' => $unverified->id]);

    $publicMsg = Message::factory()->create(['ticket_id' => $ownTicket->id, 'is_internal' => false]);
    $internalMsg = Message::factory()->create(['ticket_id' => $ownTicket->id, 'is_internal' => true]);

    $ticketLevelAttachment = Attachment::factory()->create(['ticket_id' => $ownTicket->id, 'message_id' => null]);
    $publicAttachment = Attachment::factory()->create(['ticket_id' => $ownTicket->id, 'message_id' => $publicMsg->id]);
    $internalAttachment = Attachment::factory()->create(['ticket_id' => $ownTicket->id, 'message_id' => $internalMsg->id]);

    $freshTicketAttachment = Attachment::query()->findOrFail($ticketLevelAttachment->id);
    $freshPublicAttachment = Attachment::query()->findOrFail($publicAttachment->id);
    $freshInternalAttachment = Attachment::query()->findOrFail($internalAttachment->id);

    expect($customer->can('viewAny', Ticket::class))->toBeTrue()
        ->and($customer->can('create', Ticket::class))->toBeTrue()
        ->and($customer->can('view', $ownTicket))->toBeTrue()
        ->and($customer->can('reply', $ownTicket))->toBeTrue()
        ->and($customer->can('addInternalNote', $ownTicket))->toBeFalse()
        ->and($customer->can('transitionStatus', $ownTicket))->toBeFalse()
        ->and($customer->can('assign', $ownTicket))->toBeFalse()
        ->and($customer->can('updatePriority', $ownTicket))->toBeFalse()
        ->and($customer->can('view', $otherTicket))->toBeFalse()
        ->and($customer->can('view', $guestTicket))->toBeFalse()
        ->and($customer->can('view', $publicMsg))->toBeTrue()
        ->and($customer->can('view', $internalMsg))->toBeFalse()
        ->and($customer->can('view', $freshTicketAttachment))->toBeTrue()
        ->and($customer->can('download', $freshTicketAttachment))->toBeTrue()
        ->and($customer->can('download', $freshPublicAttachment))->toBeTrue()
        ->and($customer->can('download', $freshInternalAttachment))->toBeFalse()
        ->and($unverified->can('viewAny', Ticket::class))->toBeFalse()
        ->and($unverified->can('create', Ticket::class))->toBeFalse()
        ->and($unverified->can('view', $unverifiedTicket))->toBeFalse()
        ->and(Gate::forUser($customer)->allows('manage-staff'))->toBeFalse();
});
