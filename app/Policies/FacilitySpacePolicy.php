<?php

namespace App\Policies;

use App\Models\FacilitySpace;
use App\Models\Role;
use App\Models\User;

class FacilitySpacePolicy
{
    public function viewAny(User $user): bool
    {
        return $this->hasAnyPermission($user, ['health-centers.read', 'hospital-rooms.read', 'consulting-rooms.read']);
    }

    public function view(User $user, FacilitySpace $space): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $this->withinDoctorScope($user, $space);
    }

    public function create(User $user): bool
    {
        return $this->hasAnyPermission($user, ['health-centers.create', 'hospital-rooms.create', 'consulting-rooms.create']);
    }

    public function update(User $user, FacilitySpace $space): bool
    {
        if (! $this->hasAnyPermission($user, ['health-centers.update', 'hospital-rooms.update', 'consulting-rooms.update'])) {
            return false;
        }

        return $this->withinDoctorScope($user, $space);
    }

    public function delete(User $user, FacilitySpace $space): bool
    {
        if (! $this->hasAnyPermission($user, ['health-centers.delete', 'hospital-rooms.delete', 'consulting-rooms.delete'])) {
            return false;
        }

        return $this->withinDoctorScope($user, $space);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function hasAnyPermission(User $user, array $slugs): bool
    {
        $permissions = $user->permissionSlugs();

        foreach ($slugs as $slug) {
            if (in_array($slug, $permissions, true)) {
                return true;
            }
        }

        return false;
    }

    private function withinDoctorScope(User $user, FacilitySpace $space): bool
    {
        $activeRole = $user->activeRole ?? $user->primaryRole();
        if ($activeRole?->slug === Role::SUPERUSER_SLUG || $activeRole?->slug === 'administrador') {
            return true;
        }

        if ($activeRole?->slug === 'doctor') {
            $doctor = $user->doctor()->first();
            $space->loadMissing('floor');
            $branchId = $space->floor->ambulatory_id;

            return $doctor !== null
                && $doctor->ambulatories()->where('ambulatories.id', $branchId)->exists();
        }

        return true;
    }
}
