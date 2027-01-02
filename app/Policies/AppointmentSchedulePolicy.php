<?php

namespace App\Policies;

use App\Contracts\SystemParameterServiceInterface;
use App\Models\AppointmentSchedule;
use App\Models\User;

class AppointmentSchedulePolicy
{
    public function __construct(
        protected SystemParameterServiceInterface $systemParameters,
    ) {}

    public function viewAny(User $user): bool
    {
        return in_array('appointment-organizer.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('appointment-organizer.create', $user->permissionSlugs(), true);
    }

    public function createSchedule(User $user): bool
    {
        return in_array('appointment-organizer.create', $user->permissionSlugs(), true)
            && ! $this->isDoctorScheduleManagementRestricted($user);
    }

    public function update(User $user, ?AppointmentSchedule $schedule = null): bool
    {
        return in_array('appointment-organizer.update', $user->permissionSlugs(), true);
    }

    public function renewSchedule(User $user, ?AppointmentSchedule $schedule = null): bool
    {
        return in_array('appointment-organizer.update', $user->permissionSlugs(), true)
            && ! $this->isDoctorScheduleManagementRestricted($user);
    }

    public function delete(User $user, ?AppointmentSchedule $schedule = null): bool
    {
        return in_array('appointment-organizer.delete', $user->permissionSlugs(), true);
    }

    private function isDoctorScheduleManagementRestricted(User $user): bool
    {
        $roleSlug = ($user->activeRole ?? $user->primaryRole())?->slug;

        return $roleSlug === 'doctor'
            && ! $this->systemParameters->isDoctorAllowedToManageSchedules();
    }
}
