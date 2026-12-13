<?php

namespace App\Policies;

use App\Models\NonWorkingDay;
use App\Models\User;

class NonWorkingDayPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('non-working-days.read', $user->permissionSlugs(), true);
    }

    public function view(User $user, NonWorkingDay $nonWorkingDay): bool
    {
        return in_array('non-working-days.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('non-working-days.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, ?NonWorkingDay $nonWorkingDay = null): bool
    {
        return in_array('non-working-days.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, ?NonWorkingDay $nonWorkingDay = null): bool
    {
        return in_array('non-working-days.delete', $user->permissionSlugs(), true);
    }
}
