<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;

class TelemedicineSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isActiveSuperuser($user)
            || in_array('telemedicine.read', $user->permissionSlugs(), true);
    }

    /**
     * Only the assigned doctor, the assigned patient, or an active superuser may
     * view or request an OpenVidu token for a specific consultation.
     */
    public function join(User $user, TelemedicineSession $session): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($this->isActiveSuperuser($user)) {
            return true;
        }

        return $session->isParticipant($user);
    }

    /**
     * Only the assigned doctor (with create permission) or an active superuser may
     * mutate clinical notes, recipes, lab orders, certificates, or close the call.
     */
    public function manageClinicalData(User $user, TelemedicineSession $session): bool
    {
        if ($this->isActiveSuperuser($user)) {
            return true;
        }

        if (! in_array('telemedicine.create', $user->permissionSlugs(), true)) {
            return false;
        }

        return $session->isAssignedDoctor($user);
    }

    protected function isActiveSuperuser(User $user): bool
    {
        return $user->activeRole?->slug === Role::SUPERUSER_SLUG;
    }
}
