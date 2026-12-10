<?php

namespace App\Policies;

use App\Models\ConsultingRoom;
use App\Models\User;

class ConsultingRoomPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('consulting-rooms.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('consulting-rooms.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, ConsultingRoom $consultingRoom): bool
    {
        return in_array('consulting-rooms.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, ConsultingRoom $consultingRoom): bool
    {
        return in_array('consulting-rooms.delete', $user->permissionSlugs(), true);
    }
}
