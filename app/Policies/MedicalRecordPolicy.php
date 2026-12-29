<?php

namespace App\Policies;

use App\Models\MedicalRecord;
use App\Models\User;

class MedicalRecordPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isNonPatientRole($user)
            && in_array('medical-records.read', $user->permissionSlugs(), true);
    }

    public function view(User $user, MedicalRecord $medicalRecord): bool
    {
        return $this->isNonPatientRole($user)
            && in_array('medical-records.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return $this->isNonPatientRole($user)
            && in_array('medical-records.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, MedicalRecord $medicalRecord): bool
    {
        return $this->isNonPatientRole($user)
            && in_array('medical-records.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, MedicalRecord $medicalRecord): bool
    {
        return $this->isNonPatientRole($user)
            && in_array('medical-records.delete', $user->permissionSlugs(), true);
    }

    private function isNonPatientRole(User $user): bool
    {
        $activeRole = $user->activeRole ?? $user->primaryRole();

        return $activeRole !== null && $activeRole->slug !== 'paciente';
    }
}
