<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Event;

it('renders login page without requiring a built Vite manifest and redirects guests from /portal', function () {
    $this->get('/login')->assertOk()->assertSee('Log in');
    $this->get('/portal')->assertRedirect(route('login'));
});

it('authenticates a customer on the customer guard without authenticating web and logs out cleanly', function () {
    User::factory()->agent()->create(['email' => 'portal@example.com', 'password' => 'staff-secret']);
    $customer = Customer::factory()->create(['email' => 'portal@example.com', 'password' => 'customer-secret']);

    $this->post('/login', [
        'email' => 'portal@example.com',
        'password' => 'staff-secret',
    ])->assertSessionHasErrors('email');

    $this->assertGuest('customer');
    $this->assertGuest('web');

    $this->post('/login', [
        'email' => 'PORTAL@Example.com',
        'password' => 'customer-secret',
    ])->assertRedirect(route('portal.home'));

    $this->assertAuthenticatedAs($customer, 'customer');
    $this->assertGuest('web');

    $this->get('/login')->assertRedirect(route('portal.home'));
    $this->get('/portal')->assertOk()->assertSee($customer->email);
    $this->get('/')->assertOk()->assertSee('Customer Portal');

    $this->post('/logout')->assertRedirect('/');
    $this->assertGuest('customer');
});

it('rejects invalid credentials and throttles after five failed attempts case-insensitively', function () {
    Event::fake([Lockout::class]);
    Customer::factory()->create(['email' => 'locked@example.com', 'password' => 'correct-password']);

    foreach (range(1, 5) as $attempt) {
        $email = $attempt % 2 === 0 ? 'LOCKED@example.com' : 'locked@example.com';

        $this->post('/login', [
            'email' => $email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
    }

    $this->post('/login', [
        'email' => 'Locked@Example.com',
        'password' => 'correct-password',
    ])->assertSessionHasErrors('email');

    Event::assertDispatched(Lockout::class);
    $this->assertGuest('customer');

    $this->travel(61)->seconds();

    $this->post('/login', [
        'email' => 'Locked@Example.com',
        'password' => 'correct-password',
    ])->assertRedirect(route('portal.home'));

    $this->assertAuthenticated('customer');
});
