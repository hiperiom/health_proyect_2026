<?php

namespace App\Http\Resources\HospitalRoom;

use App\Models\HospitalRoom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HospitalRoom
 */
class HospitalRoomResource extends JsonResource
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
            'floor' => $this->floor->value,
            'floorLabel' => $this->floor->label(),
            'wing' => $this->wing,
            'roomType' => $this->room_type->value,
            'roomTypeLabel' => $this->room_type->label(),
            'bedCapacity' => (int) $this->bed_capacity,
            'genderPolicy' => $this->gender_policy->value,
            'genderPolicyLabel' => $this->gender_policy->label(),
            'occupancyStatus' => $this->occupancy_status->value,
            'occupancyStatusLabel' => $this->occupancy_status->label(),
            'isolationType' => $this->isolation_type->value,
            'isolationTypeLabel' => $this->isolation_type->label(),
            'hasOxygen' => (bool) $this->has_oxygen,
            'hasSuction' => (bool) $this->has_suction,
            'hasMonitor' => (bool) $this->has_monitor,
            'hasPrivateBathroom' => (bool) $this->has_private_bathroom,
            'hasCompanionBed' => (bool) $this->has_companion_bed,
            'hasNurseCall' => (bool) $this->has_nurse_call,
            'hasAirConditioning' => (bool) $this->has_air_conditioning,
            'dailyRate' => $this->daily_rate !== null ? (float) $this->daily_rate : null,
            'notes' => $this->notes,
            'isActive' => (bool) $this->is_active,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
