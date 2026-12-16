<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PatientRelative;
use App\Models\User;

class PatientRelativePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('patient-dashboard.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, PatientRelative $relative): bool
    {
        return $this->viewAny($user) && $relative->user_id === $user->id;
    }
}
