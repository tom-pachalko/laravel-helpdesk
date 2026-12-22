<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

it('renders forgot-password page', function () {
    $this->get('/forgot-password')->assertOk()->assertSee('Forgot your password');
});

it('sends a password reset link and resets only the customer password when a staff user shares the email', function () {
    Notification::fake();
    Event::fake([PasswordReset::class]);

    $staff = User::factory()->agent()->create([
        'email' => 'shared-reset@example.com',
        'password' => 'original-staff-password',
    ]);
    $customer = Customer::factory()->create([
        'email' => 'shared-reset@example.com',
        'password' => 'old-customer-password',
    ]);

    $this->post('/forgot-password', ['email' => 'SHARED-RESET@Example.com'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status');

    Notification::assertNotSentTo($staff, ResetPassword::class);

    $token = null;
    Notification::assertSentTo($customer, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
        $token = $notification->token;

        return true;
    });

    $this->get(route('password.reset', ['token' => $token, 'email' => $customer->email]))
        ->assertOk()
        ->assertSee('Reset password');

    $this->post('/reset-password', [
        'token' => $token,
        'email' => 'SHARED-RESET@Example.com',
        'password' => 'NewCustomerPass123!',
        'password_confirmation' => 'NewCustomerPass123!',
    ])->assertRedirect(route('login'))
        ->assertSessionHas('status');

    Event::assertDispatched(PasswordReset::class);
    expect(Hash::check('NewCustomerPass123!', $customer->fresh()->password))->toBeTrue()
        ->and(Hash::check('original-staff-password', $staff->fresh()->password))->toBeTrue();
});

it('rejects unknown customer emails even when a staff user shares that email', function () {
    Notification::fake();

    User::factory()->agent()->create(['email' => 'staff-only@example.com']);

    $this->post('/forgot-password', ['email' => 'staff-only@example.com'])
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
});

it('rejects invalid reset tokens', function () {
    $customer = Customer::factory()->create([
        'email' => 'known@example.com',
        'password' => 'existing-password',
    ]);

    $this->post('/reset-password', [
        'token' => 'invalid-token',
        'email' => 'known@example.com',
        'password' => 'NewCustomerPass123!',
        'password_confirmation' => 'NewCustomerPass123!',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('existing-password', $customer->fresh()->password))->toBeTrue();
});

it('handles non-scalar email query parameters on reset form without 500', function () {
    $this->get('/reset-password/sample-token?email[]=malformed')
        ->assertOk();
});

it('throttles repeated forgot-password requests', function () {
    foreach (range(1, 6) as $attempt) {
        $this->post('/forgot-password', ['email' => "unknown{$attempt}@example.com"]);
    }

    $this->post('/forgot-password', ['email' => 'unknown7@example.com'])
        ->assertTooManyRequests();
});
