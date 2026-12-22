<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

it('registers an unverified customer, sends VerifyEmail notification, and gates /portal behind verification', function () {
    Notification::fake();

    $this->get('/register')->assertOk()->assertSee('Register');

    $this->post('/register', [
        'name' => 'Jane Doe',
        'email' => 'JANE@Example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect(route('verification.notice'));

    $customer = Customer::query()->where('email', 'jane@example.com')->firstOrFail();

    $this->assertAuthenticatedAs($customer, 'customer');
    $this->assertGuest('web');
    expect($customer->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($customer, VerifyEmail::class);

    $this->get('/portal')->assertRedirect(route('verification.notice'));
    $this->get('/verify-email')->assertOk()->assertSee('Verify your email');
});

it('allows customer registration when only a staff user has that email and rejects duplicate customer emails', function () {
    Notification::fake();
    User::factory()->agent()->create(['email' => 'overlap@example.com']);

    $this->post('/register', [
        'name' => 'First Customer',
        'email' => 'OVERLAP@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect(route('verification.notice'));

    $this->post('/logout');

    $this->post('/register', [
        'name' => 'Duplicate Customer',
        'email' => 'overlap@example.com',
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertSessionHasErrors('email');
});

it('verifies email via valid signed link, resends notification, and forbids cross-customer verification links', function () {
    Notification::fake();
    Event::fake([Verified::class]);

    $customerA = Customer::factory()->unverified()->create();
    $customerB = Customer::factory()->unverified()->create();

    $urlForA = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(30),
        ['id' => $customerA->id, 'hash' => sha1($customerA->getEmailForVerification())]
    );

    $this->actingAs($customerB, 'customer')
        ->get($urlForA)
        ->assertForbidden();

    expect($customerB->fresh()->hasVerifiedEmail())->toBeFalse();

    $this->actingAs($customerA, 'customer')
        ->post(route('verification.send'))
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($customerA, VerifyEmail::class);

    $this->actingAs($customerA, 'customer')
        ->get($urlForA)
        ->assertRedirect(route('portal.home').'?verified=1');

    expect($customerA->fresh()->hasVerifiedEmail())->toBeTrue();
    Event::assertDispatched(Verified::class);

    $this->actingAs($customerA->fresh(), 'customer')
        ->get('/verify-email')
        ->assertRedirect(route('portal.home'));
});

it('rejects tampered verification signatures and throttles repeated registration submissions', function () {
    $customer = Customer::factory()->unverified()->create();

    $validUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(30),
        ['id' => $customer->id, 'hash' => sha1($customer->getEmailForVerification())]
    );

    $this->actingAs($customer, 'customer')
        ->get($validUrl.'tampered')
        ->assertForbidden();

    expect($customer->fresh()->hasVerifiedEmail())->toBeFalse();

    foreach (range(1, 6) as $attempt) {
        $this->post('/register', [
            'name' => "User {$attempt}",
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);
    }

    $this->post('/register', [
        'name' => 'User 7',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'short',
    ])->assertTooManyRequests();
});
