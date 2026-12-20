<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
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

    public function update(User $user, Role $role): bool
    {
        return $this->isActiveSuperuser($user);
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->isActiveSuperuser($user);
    }

    public function assignPermissions(User $user, Role $role): bool
    {
        return $this->isActiveSuperuser($user);
    }

    public function assignModules(User $user, Role $role): bool
    {
        return $this->isActiveSuperuser($user);
    }

    public function assignModulePermissions(User $user, Role $role): bool
    {
        return $this->isActiveSuperuser($user);
    }
}
