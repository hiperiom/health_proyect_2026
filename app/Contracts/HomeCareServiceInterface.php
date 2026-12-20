<?php

namespace App\Contracts;

use App\Models\HomeCareConversation;
use App\Models\HomeCareMessage;
use App\Models\User;

interface HomeCareServiceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeConversationsForDoctor(User $doctorUser): array;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeConversationsForPatient(User $patientUser): array;

    /**
     * @return array<string, mixed>
     */
    public function conversationPayload(HomeCareConversation $conversation): array;

    public function storeMessage(HomeCareConversation $conversation, User $sender, string $body): HomeCareMessage;
}
