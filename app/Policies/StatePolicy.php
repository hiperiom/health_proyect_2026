<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\State;
use App\Models\User;

class StatePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (($user->activeRole ?? $user->primaryRole())?->slug === Role::SUPERUSER_SLUG) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return in_array('states.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('states.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, State $model): bool
    {
        return in_array('states.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, State $model): bool
    {
        return in_array('states.delete', $user->permissionSlugs(), true);
    }
}
