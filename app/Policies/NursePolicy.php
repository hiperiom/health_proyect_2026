<?php

namespace App\Policies;

use App\Models\Nurse;
use App\Models\User;

class NursePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('nurses.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('nurses.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, Nurse $nurse): bool
    {
        return in_array('nurses.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, Nurse $nurse): bool
    {
        return in_array('nurses.delete', $user->permissionSlugs(), true);
    }
}
