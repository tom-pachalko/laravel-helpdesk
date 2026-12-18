<?php

use App\Models\Company;
use App\Models\User;

it('attaches staff users to a company', function () {
    $company = Company::factory()->create(['name' => 'Acme Support']);
    $agent = User::factory()->agent()->create();

    $company->users()->attach($agent);

    $company->load('users');
    $agent->load('companies');

    expect($company->users)->toHaveCount(1)
        ->and($agent->companies->first()->is($company))->toBeTrue();
});
