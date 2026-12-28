<?php

namespace App\Http\Resources\EmergencyCare;

use App\Models\Doctor;
use App\Models\EmergencyCare;
use App\Models\Nurse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EmergencyCare
 */
class EmergencyCareResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $patient = $this->patient;
        $profile = $patient?->usersProfile->first();
        $dniFormatted = null;

        if ($profile !== null && filled($profile->dni)) {
            $dniFormatted = trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni);
        }

        $displayName = $this->is_unidentified
            ? ($this->unidentified_alias ?: 'Paciente NN sin identificar')
            : ($patient !== null ? $patient->name : 'Paciente no vinculado');

        return [
            'id' => $this->id,
            'eventCode' => $this->event_code,
            'isUnidentified' => $this->is_unidentified,
            'unidentifiedAlias' => $this->unidentified_alias,
            'unidentifiedNotes' => $this->unidentified_notes,
            'patientDisplayName' => $displayName,
            'patient' => $patient !== null ? [
                'id' => $patient->id,
                'name' => $patient->name,
                'email' => (string) ($patient->email ?? ''),
                'dniFormatted' => $dniFormatted,
                'phoneMobile' => $profile?->phone_mobile,
            ] : null,
            'medicalRecord' => $this->medicalRecord !== null ? [
                'id' => $this->medicalRecord->id,
                'mrn' => $this->medicalRecord->mrn,
            ] : null,
            'clinicalEpisode' => $this->clinicalEpisode !== null ? [
                'id' => $this->clinicalEpisode->id,
                'episodeCode' => $this->clinicalEpisode->episode_code,
                'status' => $this->clinicalEpisode->status->value,
                'statusLabel' => $this->clinicalEpisode->status->label(),
            ] : null,
            'healthCenterId' => $this->health_center_id,
            'healthCenterName' => $this->healthCenter?->name,
            'ambulatoryId' => $this->ambulatory_id,
            'ambulatoryName' => $this->ambulatory?->name,
            'eventType' => $this->event_type->value,
            'eventTypeLabel' => $this->event_type->label(),
            'triageLevel' => $this->triage_level->value,
            'triageLabel' => $this->triage_level->label(),
            'triageShortLabel' => $this->triage_level->shortLabel(),
            'triageColor' => $this->triage_level->colorToken(),
            'status' => $this->status->value,
            'statusLabel' => $this->status->label(),
            'isTerminal' => $this->status->isTerminal(),
            'arrivedAt' => $this->arrived_at->toIso8601String(),
            'arrivedAtInput' => $this->arrived_at->format('Y-m-d\TH:i'),
            'dischargedAt' => $this->discharged_at?->toIso8601String(),
            'incidentLocation' => $this->incident_location,
            'chiefComplaint' => $this->chief_complaint,
            'initialVitals' => $this->initial_vitals ?? [],
            'proceduresApplied' => $this->procedures_applied,
            'clinicalNotes' => $this->clinical_notes,
            'outcomeNotes' => $this->outcome_notes,
            'registeredByName' => $this->registeredBy?->name,
            'doctors' => $this->doctors->map(static function (Doctor $doctor): array {
                $prefix = $doctor->professional_prefix?->value;
                $userName = $doctor->user->name;

                return [
                    'id' => $doctor->id,
                    'name' => trim(($prefix ? $prefix.' ' : '').$userName),
                    'specialties' => $doctor->specialties->pluck('name')->values()->all(),
                ];
            })->values()->all(),
            'nurses' => $this->nurses->map(static function (Nurse $nurse): array {
                return [
                    'id' => $nurse->id,
                    'name' => $nurse->user->name,
                    'serviceArea' => $nurse->service_area?->label(),
                    'nursingLevel' => $nurse->nursing_level?->label(),
                ];
            })->values()->all(),
            'createdAt' => $this->created_at?->toIso8601String(),
            'updatedAt' => $this->updated_at?->toIso8601String(),
        ];
    }
}
