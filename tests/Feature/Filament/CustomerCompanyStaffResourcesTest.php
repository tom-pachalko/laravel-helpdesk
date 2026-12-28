<?php

use App\Enums\Role;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Ticket;
use App\Models\User;
use Livewire\Livewire;

it('shows agents a read-only list of only their companies customers and forbids Companies and Staff resources', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);

    $customerA = Customer::factory()->create(['company_id' => $companyA->id]);
    $customerB = Customer::factory()->create(['company_id' => $companyB->id]);
    $unassigned = Customer::factory()->create(['company_id' => null]);

    $this->actingAs($agentA, 'web');

    Livewire::test(ListCustomers::class)
        ->assertCanSeeTableRecords([$customerA])
        ->assertCanNotSeeTableRecords([$customerB, $unassigned])
        ->assertTableActionHidden('assignCompany', $customerA);

    $this->get('/admin/companies')->assertForbidden();
    $this->get('/admin/users')->assertForbidden();
});

it('lets admin assign a customer company in Customers and clears incompatible ticket assignees', function () {
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $admin = User::factory()->admin()->create();
    $agentA = User::factory()->agent()->create();
    $agentA->companies()->attach($companyA);

    $customer = Customer::factory()->create(['company_id' => $companyA->id]);
    $ticket = Ticket::factory()->create([
        'customer_id' => $customer->id,
        'assignee_id' => $agentA->id,
    ]);

    $this->actingAs($admin, 'web');

    Livewire::test(ListCustomers::class)
        ->callTableAction('assignCompany', $customer, ['company_id' => $companyB->id])
        ->assertHasNoTableActionErrors();

    expect($customer->fresh()->company_id)->toBe($companyB->id)
        ->and($ticket->fresh()->assignee_id)->toBeNull();
});

it('lets admin manage companies and staff, clears assignees on detachment or deactivation, and blocks deleting staff with messages or self', function () {
    $admin = User::factory()->admin()->create();
    $agent = User::factory()->agent()->create();
    $authorAgent = User::factory()->agent()->create();

    $this->actingAs($admin, 'web');

    Livewire::test(CreateCompany::class)
        ->fillForm([
            'name' => 'Orbit Ops',
            'agentIds' => [$agent->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $company = Company::query()->where('name', 'Orbit Ops')->sole();
    expect($company->users()->pluck('users.id')->all())->toBe([$agent->id]);

    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $ticket = Ticket::factory()->create(['customer_id' => $customer->id, 'assignee_id' => $agent->id]);
    Message::factory()->create(['ticket_id' => $ticket->id, 'user_id' => $authorAgent->id]);

    // Detach agent from company via EditCompany -> clears ticket assignee
    Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
        ->fillForm([
            'name' => 'Orbit Ops',
            'agentIds' => [],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($ticket->fresh()->assignee_id)->toBeNull();

    // Create new staff agent assigned to company, assign ticket, then deactivate -> clears assignee
    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'New Support',
            'email' => '  NEW.SUPPORT@Example.com ',
            'role' => Role::Agent->value,
            'is_active' => true,
            'password' => 'Password123!',
            'companyIds' => [$company->id],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $newAgent = User::query()->where('email', 'new.support@example.com')->sole();
    $ticket->update(['assignee_id' => $newAgent->id]);

    Livewire::test(EditUser::class, ['record' => $newAgent->getRouteKey()])
        ->fillForm([
            'name' => 'New Support',
            'email' => 'new.support@example.com',
            'role' => Role::Agent->value,
            'is_active' => false,
            'companyIds' => [$company->id],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($newAgent->fresh()->is_active)->toBeFalse()
        ->and($ticket->fresh()->assignee_id)->toBeNull();

    // Self-protection: admin cannot deactivate or demote their own account even if submitted
    Livewire::test(EditUser::class, ['record' => $admin->getRouteKey()])
        ->fillForm([
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => Role::Agent->value,
            'is_active' => false,
        ])
        ->call('save');

    expect($admin->fresh()->role)->toBe(Role::Admin)
        ->and($admin->fresh()->is_active)->toBeTrue();

    // Delete rules: hidden/blocked for self and staff with messages, allowed for message-less staff
    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('delete', $admin)
        ->assertTableActionHidden('delete', $authorAgent)
        ->callTableAction('delete', $newAgent);

    expect(User::query()->whereKey($newAgent->id)->exists())->toBeFalse()
        ->and(User::query()->whereKey($authorAgent->id)->exists())->toBeTrue();
});
