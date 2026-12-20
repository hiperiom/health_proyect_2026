<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        if (($user->activeRole ?? $user->primaryRole())?->slug === Role::SUPERUSER_SLUG) {
            return true;
        }

        return in_array('audit-logs.read', $user->permissionSlugs(), true);
    }
}
