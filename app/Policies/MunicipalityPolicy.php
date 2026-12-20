<?php

namespace App\Policies;

use App\Models\Municipality;
use App\Models\Role;
use App\Models\User;

class MunicipalityPolicy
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
        return in_array('municipalities.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('municipalities.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, Municipality $model): bool
    {
        return in_array('municipalities.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, Municipality $model): bool
    {
        return in_array('municipalities.delete', $user->permissionSlugs(), true);
    }
}
