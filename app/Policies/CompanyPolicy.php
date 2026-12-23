<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Customer;
use App\Models\User;

class CompanyPolicy
{
    public function viewAny(User|Customer $actor): bool
    {
        return $this->isActiveAdmin($actor);
    }

    public function view(User|Customer $actor, Company $company): bool
    {
        return $company->exists && $this->isActiveAdmin($actor);
    }

    public function create(User|Customer $actor): bool
    {
        return $this->isActiveAdmin($actor);
    }

    public function update(User|Customer $actor, Company $company): bool
    {
        return $company->exists && $this->isActiveAdmin($actor);
    }

    public function delete(User|Customer $actor, Company $company): bool
    {
        return $company->exists && $this->isActiveAdmin($actor);
    }

    private function isActiveAdmin(User|Customer $actor): bool
    {
        return $actor instanceof User
            && $actor->is_active
            && $actor->role === Role::Admin;
    }
}
