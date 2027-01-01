<?php

use App\Models\Customer;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Auth;

it('redirects unauthenticated /admin requests to /admin/login while keeping /portal redirecting to customer /login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/portal')->assertRedirect(route('login'));
    $this->get('/admin/login')->assertOk();
});

it('allows active admin and agent into /admin and blocks customers while keeping web and customer guards isolated', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->agent()->create();
    $customer = Customer::factory()->create();

    $panel = Filament::getPanel('admin');

    expect($panel->getMaxContentWidth())->toBe(Width::Full)
        ->and($panel->isSidebarCollapsibleOnDesktop())->toBeTrue()
        ->and($admin->canAccessPanel($panel))->toBeTrue()
        ->and($agent->canAccessPanel($panel))->toBeTrue();

    $this->actingAs($admin, 'web')
        ->get('/admin')
        ->assertOk();

    expect(auth('customer')->check())->toBeFalse();

    auth('web')->logout();

    $this->actingAs($customer, 'customer')
        ->get('/admin')
        ->assertRedirect('/admin/login');

    expect(auth('web')->check())->toBeFalse();

    $this->actingAs($agent, 'web')
        ->get('/admin')
        ->assertOk();
});

it('denies panel access and invalidates mid-session access when a staff user is inactive', function () {
    $inactive = User::factory()->agent()->inactive()->create();
    $panel = Filament::getPanel('admin');

    expect($inactive->canAccessPanel($panel))->toBeFalse();

    $this->actingAs($inactive, 'web')
        ->get('/admin')
        ->assertRedirect('/admin/login');

    expect(auth('web')->check())->toBeFalse();
});

it('logs out web and customer guards independently in a shared browser session without invalidating the other guard', function () {
    $admin = User::factory()->admin()->create(['password' => 'admin-pass-one']);
    $otherAgent = User::factory()->agent()->create(['password' => 'agent-pass-two']);
    $customer = Customer::factory()->create(['password' => 'customer-pass']);

    // Log both guards into the shared HTTP session and exercise AuthenticateSession on /admin
    Auth::guard('web')->login($admin);
    Auth::guard('customer')->login($customer);

    $this->get('/admin')->assertOk();
    $this->get('/portal')->assertOk();

    // 1. Logging out of Filament (/admin/logout) logs out web but keeps customer logged into /portal
    $this->post(route('filament.admin.auth.logout'))
        ->assertRedirect('/admin/login');

    Auth::forgetGuards();

    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/portal')->assertOk();

    // 2. Logging in a different staff user with a different password hash works cleanly under AuthenticateSession
    Auth::guard('web')->login($otherAgent);
    Auth::forgetGuards();

    $this->get('/admin')->assertOk();
    $this->get('/portal')->assertOk();

    // 3. Logging out of Customer Portal (/logout) logs out customer but keeps staff logged into /admin
    $this->post(route('logout'))
        ->assertRedirect('/');

    Auth::forgetGuards();

    $this->get('/portal')->assertRedirect(route('login'));
    $this->get('/admin')->assertOk();

    // 4. Deactivating staff mid-session while customer is logged in logs out only web
    Auth::guard('customer')->login($customer);
    $otherAgent->update(['is_active' => false]);
    Auth::forgetGuards();

    $this->get('/admin')->assertRedirect('/admin/login');
    Auth::forgetGuards();
    $this->get('/portal')->assertOk();
});
