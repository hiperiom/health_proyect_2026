<?php

namespace App\Policies;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

class PermissionPolicy
{
    private function isActiveSuperuser(User $user): bool
    {
        return ($user->activeRole ?? $user->primaryRole())?->slug === Role::SUPERUSER_SLUG;
    }

    public function viewAny(User $user): bool
    {
        return $this->isActiveSuperuser($user);
    }

    public function create(User $user): bool
    {
        return $this->isActiveSuperuser($user);
    }

    public function update(User $user, Permission $permission): bool
    {
        return $this->isActiveSuperuser($user);
    }

    public function delete(User $user, Permission $permission): bool
    {
        return $this->isActiveSuperuser($user);
    }
}
