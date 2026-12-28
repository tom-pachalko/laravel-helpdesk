<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User|Customer $actor): bool
    {
        return $actor instanceof User && $actor->is_active;
    }

    public function view(User|Customer $actor, Customer $customer): bool
    {
        if (! ($actor instanceof User) || ! $actor->is_active) {
            return false;
        }

        if ($actor->role === Role::Admin) {
            return true;
        }

        if ($customer->company_id === null) {
            return false;
        }

        if ($actor->relationLoaded('companies')) {
            return $actor->companies->contains('id', $customer->company_id);
        }

        return $actor->companies()->whereKey($customer->company_id)->exists();
    }

    public function assignCompany(User|Customer $actor, Customer $customer): bool
    {
        return $customer->exists
            && $actor instanceof User
            && $actor->is_active
            && $actor->role === Role::Admin;
    }
}
