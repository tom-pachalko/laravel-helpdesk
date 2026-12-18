<?php

use App\Enums\Role;
use App\Models\User;

it('can create an agent user', function () {
    $user = User::factory()->agent()->create();

    expect($user->role)->toBe(Role::Agent);
});

it('can create an admin user', function () {
    $user = User::factory()->admin()->create();

    expect($user->role)->toBe(Role::Admin);
});
