<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\PatientRelativeServiceInterface;
use App\Models\MedicalRecord;
use App\Models\Role;
use App\Models\User;

class MedicalRecordPolicy
{
    public function viewAny(User $user): bool
    {
        if ($this->activeRoleSlug($user) === 'paciente') {
            return false;
        }

        return in_array('medical-records.read', $user->permissionSlugs(), true);
    }

    public function view(User $user, MedicalRecord $medicalRecord): bool
    {
        $slug = $this->activeRoleSlug($user);

        if ($slug === null) {
            return false;
        }

        if ($slug === 'paciente') {
            if ((int) $medicalRecord->patient_user_id === (int) $user->id) {
                return true;
            }

            return app(PatientRelativeServiceInterface::class)
                ->canManageBeneficiary($user, (int) $medicalRecord->patient_user_id);
        }

        if ($slug === Role::SUPERUSER_SLUG) {
            return true;
        }

        $permissions = $user->permissionSlugs();

        return in_array('medical-records.read', $permissions, true)
            || in_array('clinical-timeline.read', $permissions, true);
    }

    public function create(User $user): bool
    {
        $slug = $this->activeRoleSlug($user);

        if ($slug === null || $slug === 'paciente') {
            return false;
        }

        return in_array('medical-records.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, MedicalRecord $medicalRecord): bool
    {
        $slug = $this->activeRoleSlug($user);

        if (! in_array($slug, [Role::SUPERUSER_SLUG, 'doctor', 'administrador'], true)) {
            return false;
        }

        return in_array('medical-records.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, MedicalRecord $medicalRecord): bool
    {
        // Medico-legal rule: Electronic Health Records can never be deleted.
        return false;
    }

    private function activeRoleSlug(User $user): ?string
    {
        $user->loadMissing('activeRole');

        return ($user->activeRole ?? $user->primaryRole())?->slug;
    }
}
