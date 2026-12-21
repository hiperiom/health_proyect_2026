<?php

namespace App\Policies;

use App\Models\HealthCenter;
use App\Models\Role;
use App\Models\User;

class HealthCenterPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->hasAnyPermission($user, ['health-centers.read', 'ambulatories.read', 'hospital-rooms.read', 'consulting-rooms.read']);
    }

    public function view(User $user, HealthCenter $item): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $this->withinDoctorScope($user, $item->id);
    }

    public function create(User $user): bool
    {
        return $this->hasAnyPermission($user, ['health-centers.create']);
    }

    public function update(User $user, HealthCenter $item): bool
    {
        if (! $this->hasAnyPermission($user, ['health-centers.update'])) {
            return false;
        }

        return $this->withinDoctorScope($user, $item->id);
    }

    public function delete(User $user, HealthCenter $item): bool
    {
        if (! $this->hasAnyPermission($user, ['health-centers.delete'])) {
            return false;
        }

        return $this->withinDoctorScope($user, $item->id);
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

    private function withinDoctorScope(User $user, int $centerId): bool
    {
        $activeRole = $user->activeRole ?? $user->primaryRole();
        if ($activeRole?->slug === Role::SUPERUSER_SLUG || $activeRole?->slug === 'administrador') {
            return true;
        }

        if ($activeRole?->slug === 'doctor') {
            $doctor = $user->doctor()->first();

            return $doctor !== null
                && $doctor->healthCenters()->where('health_centers.id', $centerId)->exists();
        }

        return true;
    }
}
