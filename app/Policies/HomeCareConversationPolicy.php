<?php

namespace App\Policies;

use App\Models\HomeCareConversation;
use App\Models\User;

class HomeCareConversationPolicy
{
    public function view(User $user, HomeCareConversation $conversation): bool
    {
        if ($conversation->patient_user_id === $user->id) {
            return true;
        }

        return $conversation->doctor?->user_id === $user->id;
    }

    public function sendMessage(User $user, HomeCareConversation $conversation): bool
    {
        return $conversation->status === HomeCareConversation::STATUS_ACTIVE
            && $this->view($user, $conversation);
    }
}
