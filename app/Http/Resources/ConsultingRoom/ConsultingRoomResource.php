<?php

namespace App\Http\Resources\ConsultingRoom;

use App\Models\ConsultingRoom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ConsultingRoom
 */
class ConsultingRoomResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'floor' => $this->floor,
            'wing' => $this->wing,
            'description' => $this->description,
            'isActive' => (bool) $this->is_active,
            'schedulesCount' => isset($this->schedules_count) ? (int) $this->schedules_count : 0,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
