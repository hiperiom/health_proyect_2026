<?php

namespace App\Policies;

use App\Models\EmergencyCare;
use App\Models\User;

class EmergencyCarePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('emergency-care.read', $user->permissionSlugs(), true);
    }

    public function view(User $user, EmergencyCare $emergencyCare): bool
    {
        return in_array('emergency-care.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('emergency-care.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, EmergencyCare $emergencyCare): bool
    {
        return in_array('emergency-care.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, EmergencyCare $emergencyCare): bool
    {
        return in_array('emergency-care.delete', $user->permissionSlugs(), true);
    }
}
