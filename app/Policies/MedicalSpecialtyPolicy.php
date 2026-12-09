<?php

namespace App\Policies;

use App\Models\MedicalSpecialty;
use App\Models\User;

class MedicalSpecialtyPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('medical-specialties.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('medical-specialties.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, MedicalSpecialty $medicalSpecialty): bool
    {
        return in_array('medical-specialties.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, MedicalSpecialty $medicalSpecialty): bool
    {
        return in_array('medical-specialties.delete', $user->permissionSlugs(), true);
    }
}
