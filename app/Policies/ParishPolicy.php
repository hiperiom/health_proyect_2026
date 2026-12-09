<?php

namespace App\Policies;

use App\Models\Parish;
use App\Models\User;

class ParishPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('parishes.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('parishes.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, Parish $parish): bool
    {
        return in_array('parishes.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, Parish $parish): bool
    {
        return in_array('parishes.delete', $user->permissionSlugs(), true);
    }
}
