<?php

namespace App\Policies;

use App\Models\StaffShift;
use App\Models\User;

class StaffShiftPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('staff-shifts.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('staff-shifts.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, StaffShift $shift): bool
    {
        return in_array('staff-shifts.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, StaffShift $shift): bool
    {
        return in_array('staff-shifts.delete', $user->permissionSlugs(), true);
    }
}
