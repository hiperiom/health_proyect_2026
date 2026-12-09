<?php

namespace App\Policies;

use App\Models\Doctor;
use App\Models\User;

class DoctorPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('doctors.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('doctors.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, Doctor $doctor): bool
    {
        return in_array('doctors.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, Doctor $doctor): bool
    {
        return in_array('doctors.delete', $user->permissionSlugs(), true);
    }
}
