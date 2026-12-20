<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class UserPolicy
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
        return in_array('users.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('users.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, User $target): bool
    {
        return in_array('users.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, User $target): bool
    {
        return in_array('users.delete', $user->permissionSlugs(), true);
    }

    public function assignRoles(User $user, User $target): bool
    {
        $slugs = $user->permissionSlugs();

        return in_array('users.assignRole', $slugs, true)
            || in_array('users.update', $slugs, true);
    }

    public function assignPermissions(User $user, User $target): bool
    {
        $slugs = $user->permissionSlugs();

        return in_array('users.assignRole', $slugs, true)
            || in_array('users.update', $slugs, true);
    }

    public function resetPassword(User $user, User $target): bool
    {
        $slugs = $user->permissionSlugs();

        return in_array('users.resetPassword', $slugs, true)
            || in_array('users.update', $slugs, true);
    }
}
