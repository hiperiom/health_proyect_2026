<?php

namespace App\Http\Resources\Doctor;

use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Models\DoctorTitle;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Doctor
 */
class DoctorResource extends JsonResource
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

        $specialties = $this->relationLoaded('specialties')
            ? $this->specialties->map(fn (MedicalSpecialty $specialty): array => [
                'id' => $specialty->id,
                'name' => $specialty->name,
                'parent_id' => $specialty->parent_id,
            ])->values()->all()
            : [];

        $titles = $this->relationLoaded('titles')
            ? $this->titles->map(fn (DoctorTitle $title): array => [
                'id' => $title->id,
                'title' => $title->title,
                'institution' => $title->institution,
                'year' => $title->year,
                'is_verified' => (bool) $title->is_verified,
                'sort_order' => (int) $title->sort_order,
            ])->values()->all()
            : [];

        $branchSpecialties = $this->specialtyIdsByBranch();

        $healthCenters = $this->relationLoaded('healthCenters')
            ? $this->healthCenters->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
            ])->values()->all()
            : [];

        $practiceLocations = $this->relationLoaded('ambulatories')
            ? $this->ambulatories->map(fn (Ambulatory $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'healthCenterId' => $branch->health_center_id !== null ? (int) $branch->health_center_id : null,
                'healthCenterName' => $branch->relationLoaded('healthCenter') ? $branch->healthCenter?->name : null,
                'specialtyIds' => $branchSpecialties[$branch->id] ?? array_map(fn (array $s): int => $s['id'], $specialties),
            ])->values()->all()
            : [];

        $attentionDays = $this->relationLoaded('appointmentSchedules')
            ? $this->appointmentSchedules
                ->flatMap(fn (AppointmentSchedule $schedule): array => is_array($schedule->work_days) ? $schedule->work_days : [])
                ->map(fn (mixed $day): int => (int) $day)
                ->filter(fn (int $day): bool => $day >= 1 && $day <= 7)
                ->unique()
                ->sort()
                ->values()
                ->all()
            : [];

        return [
            'id' => $this->id,
            'userId' => $this->user_id,
            'name' => $user?->name ?? '',
            'email' => $user?->email ?? '',
            'status' => $user?->status?->value,
            'statusLabel' => $user?->status?->label(),
            'statusColorClass' => $user?->status?->colorClass(),
            'licenseNumber' => $this->license_number,
            'hireDate' => $this->hire_date?->toDateString(),
            'bio' => $this->bio,
            'signatureUrl' => $this->signature_url,
            'stampUrl' => $this->stamp_url,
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
            'specialtyIds' => array_map(fn (array $s): int => $s['id'], $specialties),
            'specialties' => $specialties,
            'healthCenterIds' => array_map(fn (array $c): int => $c['id'], $healthCenters),
            'healthCenters' => $healthCenters,
            'ambulatoryIds' => array_map(fn (array $loc): int => $loc['id'], $practiceLocations),
            'branchSpecialties' => $branchSpecialties,
            'practiceLocations' => $practiceLocations,
            'attentionDays' => $attentionDays,
            'hasAgenda' => (bool) ($this->is_active && ($this->has_bookable_agenda ?? false)),
            'bookableSpecialtyId' => isset($this->bookable_specialty_id)
                ? (int) $this->bookable_specialty_id
                : null,
            'titles' => $titles,
            'titlesCount' => count($titles),
            'verifiedTitlesCount' => count(array_filter($titles, fn (array $t): bool => $t['is_verified'])),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
