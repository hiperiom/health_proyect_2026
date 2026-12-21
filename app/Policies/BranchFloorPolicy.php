<?php

namespace App\Policies;

use App\Models\BranchFloor;
use App\Models\Role;
use App\Models\User;

class BranchFloorPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->hasAnyPermission($user, ['health-centers.read', 'ambulatories.read']);
    }

    public function view(User $user, BranchFloor $floor): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        return $this->withinDoctorScope($user, $floor->ambulatory_id);
    }

    public function create(User $user): bool
    {
        return $this->hasAnyPermission($user, ['health-centers.create', 'ambulatories.update']);
    }

    public function update(User $user, BranchFloor $floor): bool
    {
        if (! $this->hasAnyPermission($user, ['health-centers.update', 'ambulatories.update'])) {
            return false;
        }

        return $this->withinDoctorScope($user, $floor->ambulatory_id);
    }

    public function delete(User $user, BranchFloor $floor): bool
    {
        if (! $this->hasAnyPermission($user, ['health-centers.delete', 'ambulatories.delete'])) {
            return false;
        }

        return $this->withinDoctorScope($user, $floor->ambulatory_id);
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

    private function withinDoctorScope(User $user, int $branchId): bool
    {
        $activeRole = $user->activeRole ?? $user->primaryRole();
        if ($activeRole?->slug === Role::SUPERUSER_SLUG || $activeRole?->slug === 'administrador') {
            return true;
        }

        if ($activeRole?->slug === 'doctor') {
            $doctor = $user->doctor()->first();

            return $doctor !== null
                && $doctor->ambulatories()->where('ambulatories.id', $branchId)->exists();
        }

        return true;
    }
}
