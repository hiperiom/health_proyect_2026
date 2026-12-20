<?php

namespace App\Services\HomeCare;

use App\Contracts\HomeCareServiceInterface;
use App\Http\Resources\HomeCare\HomeCareConversationSummaryResource;
use App\Models\HomeCareConversation;
use App\Models\HomeCareMessage;
use App\Models\User;

class HomeCareService implements HomeCareServiceInterface
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeConversationsForDoctor(User $doctorUser): array
    {
        $doctorId = $doctorUser->doctor?->id;

        if ($doctorId === null) {
            return [];
        }

        $conversations = HomeCareConversation::query()
            ->where('doctor_id', $doctorId)
            ->where('status', HomeCareConversation::STATUS_ACTIVE)
            ->with([
                'patient:id,name',
                'doctor.user:id,name',
                'latestMessage.sender:id,name',
            ])
            ->orderByDesc('activated_at')
            ->get();

        return HomeCareConversationSummaryResource::collection($conversations)->resolve();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeConversationsForPatient(User $patientUser): array
    {
        $conversations = HomeCareConversation::query()
            ->where('patient_user_id', $patientUser->id)
            ->where('status', HomeCareConversation::STATUS_ACTIVE)
            ->with([
                'patient:id,name',
                'doctor.user:id,name',
                'latestMessage.sender:id,name',
            ])
            ->orderByDesc('activated_at')
            ->get();

        return HomeCareConversationSummaryResource::collection($conversations)->resolve();
    }

    /**
     * @return array<string, mixed>
     */
    public function conversationPayload(HomeCareConversation $conversation): array
    {
        $conversation->load([
            'patient:id,name',
            'doctor.user:id,name',
        ]);

        $doctorUser = $conversation->doctor?->user;
        $messages = $conversation->messages()
            ->with('sender:id,name')
            ->get()
            ->map(fn (HomeCareMessage $message): array => [
                'id' => $message->id,
                'senderUserId' => $message->sender_user_id,
                'senderName' => $message->sender->name,
                'body' => $message->body,
                'createdAt' => $message->created_at?->toISOString(),
            ])
            ->all();

        return [
            'id' => $conversation->id,
            'status' => $conversation->status,
            'activatedAt' => $conversation->activated_at?->toISOString(),
            'patientName' => $conversation->patient->name,
            'doctorName' => $doctorUser?->name ?? 'Médico',
            'messages' => $messages,
        ];
    }

    public function storeMessage(HomeCareConversation $conversation, User $sender, string $body): HomeCareMessage
    {
        return $conversation->messages()->create([
            'sender_user_id' => $sender->id,
            'body' => $body,
        ]);
    }
}
