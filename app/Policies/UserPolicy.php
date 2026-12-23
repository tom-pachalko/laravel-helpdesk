<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User|Customer $actor): bool
    {
        return $this->isActiveAdmin($actor);
    }

    public function view(User|Customer $actor, User $target): bool
    {
        return $target->exists && $this->isActiveAdmin($actor);
    }

    public function create(User|Customer $actor): bool
    {
        return $this->isActiveAdmin($actor);
    }

    public function update(User|Customer $actor, User $target): bool
    {
        return $target->exists && $this->isActiveAdmin($actor);
    }

    public function delete(User|Customer $actor, User $target): bool
    {
        return $target->exists
            && $actor instanceof User
            && $this->isActiveAdmin($actor)
            && $actor->id !== $target->id
            && ! $target->messages()->exists();
    }

    private function isActiveAdmin(User|Customer $actor): bool
    {
        return $actor instanceof User
            && $actor->is_active
            && $actor->role === Role::Admin;
    }
}
