<?php

namespace App\Http\Resources\Nurse;

use App\Models\Nurse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Nurse
 */
class NurseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $this->relationLoaded('user') ? $this->user : null;
        $profile = $user !== null && $user->relationLoaded('usersProfile')
            ? $user->usersProfile->first()
            : null;

        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'name' => $user?->name ?? '',
            'email' => $user?->email ?? '',
            'status' => $user?->status?->value,
            'statusLabel' => $user?->status?->label(),
            'statusColorClass' => $user?->status?->colorClass(),
            'licenseNumber' => $this->license_number,
            'nursingLevel' => $this->nursing_level?->value,
            'nursingLevelLabel' => $this->nursing_level?->label(),
            'serviceArea' => $this->service_area?->value,
            'serviceAreaLabel' => $this->service_area?->label(),
            'shift' => $this->shift?->value,
            'shiftLabel' => $this->shift?->label(),
            'hireDate' => $this->hire_date?->toDateString(),
            'hasBlsCertification' => (bool) $this->has_bls_certification,
            'emergencyContactName' => $this->emergency_contact_name,
            'emergencyContactPhone' => $this->emergency_contact_phone,
            'shiftNotes' => $this->shift_notes,
            'isActive' => (bool) $this->is_active,
            'usersProfileId' => $profile?->id,
            'photoUrl' => $profile?->photo_url,
            'firstName' => $profile?->first_name,
            'lastName' => $profile?->last_name,
            'nacionality' => $profile?->nacionality?->value,
            'dni' => $profile?->dni,
            'birthDate' => $profile?->birth_date?->toDateString(),
            'gender' => $profile?->gender?->value,
            'phoneMobile' => $profile?->phone_mobile,
            'phoneLandline' => $profile?->phone_landline,
            'stateId' => $profile?->state_id,
            'stateName' => $profile && $profile->relationLoaded('state') ? $profile->state?->name : null,
            'municipalityId' => $profile?->municipality_id,
            'municipalityName' => $profile && $profile->relationLoaded('municipality') ? $profile->municipality?->name : null,
            'parishId' => $profile?->parish_id,
            'parishName' => $profile && $profile->relationLoaded('parish') ? $profile->parish?->name : null,
            'address' => $profile?->address,
            'healthCenterIds' => $this->relationLoaded('healthCenters')
                ? $this->healthCenters->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all()
                : [],
            'ambulatoryIds' => $this->relationLoaded('ambulatories')
                ? $this->ambulatories->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all()
                : [],
            'healthCenters' => $this->relationLoaded('healthCenters')
                ? $this->healthCenters->map(static fn ($center): array => [
                    'id' => (int) $center->id,
                    'name' => (string) $center->name,
                ])->values()->all()
                : [],
            'ambulatories' => $this->relationLoaded('ambulatories')
                ? $this->ambulatories->map(static fn ($branch): array => [
                    'id' => (int) $branch->id,
                    'name' => (string) $branch->name,
                    'healthCenterId' => $branch->health_center_id !== null ? (int) $branch->health_center_id : null,
                ])->values()->all()
                : [],
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
