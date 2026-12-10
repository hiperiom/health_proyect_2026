<?php

namespace App\Policies;

use App\Models\NursingCareRecord;
use App\Models\User;

class NursingCarePolicy
{
    public function viewAny(User $user): bool
    {
        return in_array('nursing-care.read', $user->permissionSlugs(), true);
    }

    public function create(User $user): bool
    {
        return in_array('nursing-care.create', $user->permissionSlugs(), true);
    }

    public function update(User $user, ?NursingCareRecord $record = null): bool
    {
        return in_array('nursing-care.update', $user->permissionSlugs(), true);
    }

    public function delete(User $user, NursingCareRecord $record): bool
    {
        return in_array('nursing-care.delete', $user->permissionSlugs(), true);
    }
}
