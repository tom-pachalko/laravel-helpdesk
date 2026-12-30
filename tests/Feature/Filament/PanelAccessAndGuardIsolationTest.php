<?php

use App\Models\Customer;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Enums\Width;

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
