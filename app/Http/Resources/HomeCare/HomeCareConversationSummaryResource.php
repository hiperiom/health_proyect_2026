<?php

namespace App\Http\Resources\HomeCare;

use App\Models\Doctor;
use App\Models\HomeCareConversation;
use App\Models\HomeCareMessage;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HomeCareConversation
 */
class HomeCareConversationSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $patient = $this->relationLoaded('patient') ? $this->patient : null;
        $doctor = $this->relationLoaded('doctor') ? $this->doctor : null;
        $doctorUser = $doctor instanceof Doctor && $doctor->relationLoaded('user')
            ? $doctor->user
            : null;
        $latestMessage = $this->relationLoaded('latestMessage') ? $this->latestMessage : null;
        $sender = $latestMessage instanceof HomeCareMessage && $latestMessage->relationLoaded('sender')
            ? $latestMessage->sender
            : null;

        return [
            'id' => $this->id,
            'patientName' => $patient instanceof User ? $patient->name : '',
            'doctorName' => $doctorUser instanceof User ? $doctorUser->name : '',
            'activatedAt' => $this->activated_at?->toISOString(),
            'latestMessage' => $latestMessage instanceof HomeCareMessage ? [
                'body' => $latestMessage->body,
                'senderName' => $sender instanceof User ? $sender->name : '',
                'createdAt' => $latestMessage->created_at?->toISOString(),
            ] : null,
        ];
    }
}
