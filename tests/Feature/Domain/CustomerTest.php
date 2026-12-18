<?php

use App\Models\Company;
use App\Models\Customer;

it('can belong to a company optionally', function () {
    $company = Company::factory()->create();
    $withCompany = Customer::factory()->create(['company_id' => $company->id]);
    $guestAccount = Customer::factory()->create(['company_id' => null]);

    $withCompany->load('company');
    $guestAccount->load('company');

    expect($withCompany->company->is($company))->toBeTrue()
        ->and($guestAccount->company)->toBeNull();
});
