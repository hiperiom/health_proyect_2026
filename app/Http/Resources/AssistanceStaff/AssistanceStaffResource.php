<?php

namespace App\Http\Resources\AssistanceStaff;

use App\Models\AssistanceStaff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AssistanceStaff
 */
class AssistanceStaffResource extends JsonResource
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
            'employeeCode' => $this->employee_code,
            'position' => $this->position?->value,
            'positionLabel' => $this->position?->label(),
            'serviceArea' => $this->service_area?->value,
            'serviceAreaLabel' => $this->service_area?->label(),
            'shift' => $this->shift?->value,
            'shiftLabel' => $this->shift?->label(),
            'employmentType' => $this->employment_type?->value,
            'employmentTypeLabel' => $this->employment_type?->label(),
            'hireDate' => $this->hire_date?->toDateString(),
            'workstation' => $this->workstation,
            'internalExtension' => $this->internal_extension,
            'supervisorName' => $this->supervisor_name,
            'hasBiosecurityTraining' => (bool) $this->has_biosecurity_training,
            'emergencyContactName' => $this->emergency_contact_name,
            'emergencyContactPhone' => $this->emergency_contact_phone,
            'operationalNotes' => $this->operational_notes,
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
