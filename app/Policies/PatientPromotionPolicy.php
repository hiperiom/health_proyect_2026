<?php

namespace App\Policies;

use App\Models\PatientPromotion;
use App\Models\User;

class PatientPromotionPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('patient-promotions.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('patient-promotions.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, PatientPromotion $promotion): bool
    {
        return in_array('patient-promotions.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, PatientPromotion $promotion): bool
    {
        return in_array('patient-promotions.delete', $user->permissionSlugs(), true);
    }
}
