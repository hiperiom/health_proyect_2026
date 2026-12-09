<?php

namespace App\Http\Resources\Doctor;

use App\Models\Doctor;
use App\Models\DoctorTitle;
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
            'titles' => $titles,
            'titlesCount' => count($titles),
            'verifiedTitlesCount' => count(array_filter($titles, fn (array $t): bool => $t['is_verified'])),
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
