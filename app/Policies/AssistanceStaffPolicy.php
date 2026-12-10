<?php

namespace App\Policies;

use App\Models\AssistanceStaff;
use App\Models\User;

class AssistanceStaffPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('assistance-staff.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('assistance-staff.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, AssistanceStaff $staff): bool
    {
        return in_array('assistance-staff.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, AssistanceStaff $staff): bool
    {
        return in_array('assistance-staff.delete', $user->permissionSlugs(), true);
    }
}
