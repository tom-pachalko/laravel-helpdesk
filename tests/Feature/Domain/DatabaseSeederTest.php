<?php

use App\Models\Customer;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('seeds demo staff, customer, and tickets', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('email', 'admin@example.com')->exists())->toBeTrue()
        ->and(User::query()->where('email', 'agent@example.com')->exists())->toBeTrue()
        ->and(Customer::query()->where('email', 'customer@example.com')->exists())->toBeTrue()
        ->and(Ticket::query()->whereNotNull('company_id')->count())->toBeGreaterThan(0)
        ->and(Ticket::query()->whereNull('company_id')->count())->toBeGreaterThan(0);
});
