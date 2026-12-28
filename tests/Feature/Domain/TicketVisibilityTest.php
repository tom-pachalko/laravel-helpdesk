<?php

use App\Models\Company;
use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;

it('lets admin see all tickets', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->create();
    $customer = Customer::factory()->create(['company_id' => $company->id]);

    Ticket::factory()->create(['customer_id' => $customer->id]);
    Ticket::factory()->create(['customer_id' => null]);

    expect(Ticket::query()->visibleTo($admin)->count())->toBe(2);
});

it('lets agent see own company tickets and company-less guest or unassigned-customer tickets', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $agent->companies()->attach($companyA);

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);
    $unassignedCustomer = Customer::factory()->create(['company_id' => null]);

    $ownTicket = Ticket::factory()->create(['customer_id' => $customerA->id]);
    Ticket::factory()->create(['customer_id' => $customerB->id]);
    $unassignedCustomerTicket = Ticket::factory()->create(['customer_id' => $unassignedCustomer->id]);
    $guestTicket = Ticket::factory()->create(['customer_id' => null]);

    expect(Ticket::query()->visibleTo($agent)->pluck('id')->all())
        ->toEqualCanonicalizing([$ownTicket->id, $unassignedCustomerTicket->id, $guestTicket->id]);
});
