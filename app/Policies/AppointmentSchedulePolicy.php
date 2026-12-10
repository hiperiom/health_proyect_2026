<?php

namespace App\Policies;

use App\Models\AppointmentSchedule;
use App\Models\User;

class AppointmentSchedulePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('appointment-organizer.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('appointment-organizer.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, ?AppointmentSchedule $schedule = null): bool
    {
        return in_array('appointment-organizer.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, ?AppointmentSchedule $schedule = null): bool
    {
        return in_array('appointment-organizer.delete', $user->permissionSlugs(), true);
    }
}
