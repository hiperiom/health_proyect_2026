<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class SystemParameterPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('system-parameters.read', $user->permissionSlugs(), true);
    }

    public function update(User $user): bool
    {
        return in_array('system-parameters.update', $user->permissionSlugs(), true);
    }

    public function updateBranding(User $user): bool
    {
        return ($user->activeRole ?? $user->primaryRole())?->slug === Role::SUPERUSER_SLUG
            && in_array('system-parameters.update', $user->permissionSlugs(), true);
    }

    public function updateFeatures(User $user): bool
    {
        return ($user->activeRole ?? $user->primaryRole())?->slug === Role::SUPERUSER_SLUG
            && in_array('system-parameters.update', $user->permissionSlugs(), true);
    }
}
