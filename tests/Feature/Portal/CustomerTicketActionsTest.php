<?php

use App\Actions\Tickets\AddCustomerReply;
use App\Actions\Tickets\ClaimGuestTicket;
use App\Actions\Tickets\CreateCustomerTicket;
use App\Enums\TicketPriority;
use App\Enums\TicketStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Support\Str;

it('creates a customer ticket inheriting company_id and initial customer-authored public message', function () {
    $company = Company::factory()->create();
    $customerWithCompany = Customer::factory()->create([
        'company_id' => $company->id,
        'name' => 'Alice Corp',
        'email' => 'ALICE@Corp.test',
    ]);
    $customerWithoutCompany = Customer::factory()->create(['company_id' => null]);

    $companyTicket = app(CreateCustomerTicket::class)->execute(
        customer: $customerWithCompany,
        subject: '  SSO certificate renewal  ',
        body: '  Please update our SAML metadata.  ',
    );
    $directTicket = app(CreateCustomerTicket::class)->execute(
        customer: $customerWithoutCompany,
        subject: 'General question',
        body: 'Hello support.',
    );

    expect($companyTicket->company_id)->toBe($company->id)
        ->and($companyTicket->customer_id)->toBe($customerWithCompany->id)
        ->and($companyTicket->assignee_id)->toBeNull()
        ->and($companyTicket->status)->toBe(TicketStatus::Open)
        ->and($companyTicket->priority)->toBe(TicketPriority::Medium)
        ->and($companyTicket->requester_name)->toBe('Alice Corp')
        ->and($companyTicket->requester_email)->toBe('alice@corp.test')
        ->and(Str::isUuid($companyTicket->tracking_token))->toBeTrue()
        ->and($directTicket->company_id)->toBeNull();

    $firstMessage = $companyTicket->messages()->sole();
    expect($firstMessage->customer_id)->toBe($customerWithCompany->id)
        ->and($firstMessage->user_id)->toBeNull()
        ->and($firstMessage->is_internal)->toBeFalse()
        ->and($firstMessage->body)->toBe('Please update our SAML metadata.');
});

it('applies Version B status transitions and bumps updated_at on customer reply', function (TicketStatus $initial, TicketStatus $expected) {
    $customer = Customer::factory()->create();
    $past = now()->subHour();
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'status' => $initial,
        'updated_at' => $past,
    ]);

    $message = app(AddCustomerReply::class)->execute($customer, $ticket, '  Follow-up details  ');

    $freshTicket = $ticket->fresh();

    expect($message->customer_id)->toBe($customer->id)
        ->and($message->user_id)->toBeNull()
        ->and($message->is_internal)->toBeFalse()
        ->and($message->body)->toBe('Follow-up details')
        ->and($freshTicket->status)->toBe($expected)
        ->and($freshTicket->updated_at->gt($past))->toBeTrue();
})->with([
    'open stays open' => [TicketStatus::Open, TicketStatus::Open],
    'in_progress stays in_progress' => [TicketStatus::InProgress, TicketStatus::InProgress],
    'waiting_customer moves to in_progress' => [TicketStatus::WaitingCustomer, TicketStatus::InProgress],
    'resolved moves to in_progress' => [TicketStatus::Resolved, TicketStatus::InProgress],
    'closed reopens to open' => [TicketStatus::Closed, TicketStatus::Open],
]);

it('claims an unclaimed guest ticket with matching verified email, inherits company_id, and rotates tracking_token', function () {
    $company = Company::factory()->create();
    $customer = Customer::factory()->create([
        'company_id' => $company->id,
        'email' => 'claimant@example.com',
    ]);
    $guestTicket = Ticket::factory()->create([
        'company_id' => null,
        'customer_id' => null,
        'requester_email' => 'CLAIMANT@Example.com',
    ]);
    $originalToken = $guestTicket->tracking_token;

    $claimed = app(ClaimGuestTicket::class)->execute($customer, "  {$originalToken}  ");

    expect($claimed)->not->toBeNull()
        ->and($claimed->id)->toBe($guestTicket->id)
        ->and($claimed->customer_id)->toBe($customer->id)
        ->and($claimed->company_id)->toBe($company->id)
        ->and($claimed->tracking_token)->not->toBe($originalToken)
        ->and(Str::isUuid($claimed->tracking_token))->toBeTrue();
});

it('prioritizes customer company_id over guest ticket company_id and preserves ticket company_id when customer has none', function () {
    $customerCompany = Company::factory()->create();
    $otherCompany = Company::factory()->create();

    $customerWithCompany = Customer::factory()->create([
        'company_id' => $customerCompany->id,
        'email' => 'with-company@example.com',
    ]);
    $customerWithoutCompany = Customer::factory()->create([
        'company_id' => null,
        'email' => 'no-company@example.com',
    ]);

    $ticketForCompanyCustomer = Ticket::factory()->create([
        'company_id' => $otherCompany->id,
        'customer_id' => null,
        'requester_email' => 'with-company@example.com',
    ]);
    $ticketForCompanylessCustomer = Ticket::factory()->create([
        'company_id' => $otherCompany->id,
        'customer_id' => null,
        'requester_email' => 'no-company@example.com',
    ]);

    $action = app(ClaimGuestTicket::class);

    expect($action->execute($customerWithCompany, $ticketForCompanyCustomer->tracking_token)->company_id)
        ->toBe($customerCompany->id)
        ->and($action->execute($customerWithoutCompany, $ticketForCompanylessCustomer->tracking_token)->company_id)
        ->toBe($otherCompany->id);
});

it('refuses to claim when customer is unverified, email differs, token is unknown, or ticket is already owned', function () {
    $verified = Customer::factory()->create(['email' => 'owner@example.com']);
    $unverified = Customer::factory()->unverified()->create(['email' => 'owner2@example.com']);
    $otherCustomer = Customer::factory()->create(['email' => 'other@example.com']);

    $unverifiedMatchTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'owner2@example.com']);
    $otherEmailTicket = Ticket::factory()->create(['customer_id' => null, 'requester_email' => 'someone-else@example.com']);
    $alreadyOwnedTicket = Ticket::factory()->create(['customer_id' => $otherCustomer->id, 'requester_email' => 'owner@example.com']);

    $action = app(ClaimGuestTicket::class);

    expect($action->execute($unverified, $unverifiedMatchTicket->tracking_token))->toBeNull()
        ->and($action->execute($verified, $otherEmailTicket->tracking_token))->toBeNull()
        ->and($action->execute($verified, $alreadyOwnedTicket->tracking_token))->toBeNull()
        ->and($action->execute($verified, '00000000-0000-0000-0000-000000000000'))->toBeNull()
        ->and($action->execute($verified, '   '))->toBeNull();
});
