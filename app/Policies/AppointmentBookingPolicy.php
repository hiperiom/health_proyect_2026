<?php

namespace App\Policies;

use App\Models\User;

class AppointmentBookingPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('new-appointment.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('new-appointment.create', $user->permissionSlugs(), true);
    }
}
