<?php

use App\Models\Company;
use App\Models\Ticket;
use App\Models\User;

it('lets admin see all tickets', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->create();
    Ticket::factory()->create(['company_id' => $company->id]);
    Ticket::factory()->create(['company_id' => null]);

    expect(Ticket::query()->visibleTo($admin)->count())->toBe(2);
});

it('lets agent see own company tickets and company-less tickets', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $agent = User::factory()->agent()->create();
    $agent->companies()->attach($companyA);

    Ticket::factory()->create(['company_id' => $companyA->id]);
    Ticket::factory()->create(['company_id' => $companyB->id]);
    Ticket::factory()->create(['company_id' => null]);

    expect(Ticket::query()->visibleTo($agent)->count())->toBe(2);
});
