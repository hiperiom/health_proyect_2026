<?php

namespace App\Policies;

use App\Models\Ambulatory;
use App\Models\User;

class AmbulatoryPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('ambulatories.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('ambulatories.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, Ambulatory $ambulatory): bool
    {
        return in_array('ambulatories.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, Ambulatory $ambulatory): bool
    {
        return in_array('ambulatories.delete', $user->permissionSlugs(), true);
    }
}
