<?php

namespace App\Policies;

use App\Models\HospitalRoom;
use App\Models\User;

class HospitalRoomPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('hospital-rooms.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('hospital-rooms.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, HospitalRoom $hospitalRoom): bool
    {
        return in_array('hospital-rooms.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, HospitalRoom $hospitalRoom): bool
    {
        return in_array('hospital-rooms.delete', $user->permissionSlugs(), true);
    }
}
