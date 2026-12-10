<?php

namespace App\Policies;

use App\Models\HealthCenter;
use App\Models\User;

class HealthCenterPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('health-centers.read', $user->permissionSlugs(), true);
    }

    public function view(User $user, HealthCenter $item): bool
    {
        return in_array('health-centers.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('health-centers.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, HealthCenter $item): bool
    {
        return in_array('health-centers.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, HealthCenter $item): bool
    {
        return in_array('health-centers.delete', $user->permissionSlugs(), true);
    }
}
