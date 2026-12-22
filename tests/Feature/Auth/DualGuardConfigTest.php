<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

it('keeps web as the default guard and isolates web and customer guards', function () {
    $staff = User::factory()->agent()->create();
    $customer = Customer::factory()->create();

    expect(config('auth.defaults.guard'))->toBe('web')
        ->and(config('auth.defaults.passwords'))->toBe('users');

    Auth::guard('customer')->login($customer);

    expect(Auth::guard('customer')->check())->toBeTrue()
        ->and(Auth::guard('customer')->id())->toBe($customer->id)
        ->and(Auth::guard('web')->check())->toBeFalse();

    Auth::guard('customer')->logout();
    Auth::guard('web')->login($staff);

    expect(Auth::guard('web')->check())->toBeTrue()
        ->and(Auth::guard('customer')->check())->toBeFalse();
});

it('implements MustVerifyEmail on Customer', function () {
    $customer = Customer::factory()->unverified()->create();

    expect($customer)->toBeInstanceOf(MustVerifyEmail::class)
        ->and($customer->hasVerifiedEmail())->toBeFalse();
});

it('stores customer reset tokens in customer_password_reset_tokens even when a staff user shares the email', function () {
    User::factory()->agent()->create(['email' => 'shared@example.com']);
    $customer = Customer::factory()->create(['email' => 'shared@example.com']);

    $token = Password::broker('customers')->createToken($customer);

    expect($token)->not->toBeEmpty()
        ->and(DB::table('customer_password_reset_tokens')->where('email', 'shared@example.com')->count())->toBe(1)
        ->and(DB::table('password_reset_tokens')->count())->toBe(0);
});
