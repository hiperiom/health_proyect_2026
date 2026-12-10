<?php

namespace App\Http\Resources\MedicalRecord;

use App\Models\MedicalRecord;
use App\Support\MrnGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MedicalRecord
 */
class MedicalRecordResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->patient?->usersProfile?->first();
        $dniFormatted = $profile
            ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
            : null;

        return [
            'id' => $this->id,
            'mrn' => $this->mrn,
            'mrn_verified' => MrnGenerator::verify($this->mrn),
            'fhir_uuid' => $this->fhir_uuid,
            'status' => $this->status,
            'blood_type' => $this->blood_type,
            'allergies' => $this->allergies ?? [],
            'allergies_count' => count($this->allergies ?? []),
            'chronic_medications' => $this->chronic_medications ?? [],
            'medical_history' => $this->medical_history,
            'surgical_history' => $this->surgical_history,
            'family_history' => $this->family_history,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'emergency_contact_relationship' => $this->emergency_contact_relationship,
            'episodes_count' => (int) ($this->episodes_count ?? 0),
            'open_episodes_count' => (int) ($this->open_episodes_count ?? 0),
            'emergency_episodes_count' => (int) ($this->emergency_episodes_count ?? 0),
            'activities_count' => (int) ($this->activities_count ?? 0),
            'opened_at' => $this->opened_at?->toIso8601String(),
            'opened_by_name' => $this->openedBy?->name,
            'patient' => [
                'id' => $this->patient?->id,
                'name' => $this->patient?->name ?? 'Paciente sin nombre',
                'email' => $this->patient?->email,
                'dni' => $dniFormatted,
                'age' => $profile?->birth_date?->age,
                'gender' => $profile?->gender?->label(),
                'phone' => $profile?->phone_mobile,
            ],
        ];
    }
}
