<?php

namespace App\Services\ClinicalTimeline;

use App\Contracts\ClinicalTimelineQueryServiceInterface;
use App\Enums\ClinicalActivityType;
use App\Enums\ClinicalEpisodeType;
use App\Models\ClinicalActivity;
use App\Models\ClinicalEpisode;
use App\Models\MedicalRecord;
use App\Support\MrnGenerator;
use Illuminate\Support\Carbon;

class ClinicalTimelineQueryService implements ClinicalTimelineQueryServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getTimelinePayload(?int $recordId = null): array
    {
        $allRecords = MedicalRecord::query()
            ->with(['patient.usersProfile'])
            ->withCount(['episodes', 'activities'])
            ->latest('opened_at')
            ->get();

        $patientOptions = $allRecords->map(function (MedicalRecord $rec): array {
            $profile = $rec->patient?->usersProfile?->first();
            $dni = $profile
                ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
                : null;

            return [
                'id' => $rec->id,
                'mrn' => $rec->mrn,
                'patient_name' => $rec->patient?->name ?? 'Paciente',
                'dni' => $dni,
                'blood_type' => $rec->blood_type,
                'status' => $rec->status,
                'episodes_count' => (int) ($rec->episodes_count ?? 0),
                'activities_count' => (int) ($rec->activities_count ?? 0),
            ];
        })->values()->all();

        if ($allRecords->isEmpty()) {
            return [
                'patients' => [],
                'selectedRecord' => null,
                'episodes' => [],
                'events' => [],
                'stats' => [
                    'totalEvents' => 0,
                    'emergencies' => 0,
                    'consultations' => 0,
                    'labs' => 0,
                    'referrals' => 0,
                ],
            ];
        }

        $selected = $recordId !== null
            ? $allRecords->firstWhere('id', $recordId)
            : $allRecords->first();

        if ($selected === null) {
            $selected = $allRecords->first();
        }

        $selected->load([
            'patient.usersProfile',
            'openedBy:id,name',
            'episodes' => fn ($q) => $q->with([
                'specialty:id,name',
                'attendingDoctor.user:id,name',
                'ambulatory:id,name',
            ])->withCount('activities')->latest('opened_at'),
            'activities' => fn ($q) => $q->with([
                'episode:id,episode_code,episode_type,status,triage_level',
                'specialty:id,name',
                'doctor.user:id,name',
                'ambulatory:id,name',
                'appointmentBooking',
                'performedBy:id,name',
            ])->latest('occurred_at'),
        ]);

        $profile = $selected->patient?->usersProfile?->first();
        $dniFormatted = $profile
            ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
            : null;

        $events = [];

        // 1. All clinical activities (planned consultations, follow-ups, emergencies, labs, specialist referrals)
        foreach ($selected->activities as $act) {
            $events[] = $this->mapActivityEvent($act);
        }

        // 2. Episode discharge / closure milestones
        foreach ($selected->episodes as $ep) {
            if ($ep->closed_at !== null) {
                $events[] = $this->mapEpisodeClosedMilestone($ep);
            }
        }

        // 3. Electronic Health Record opening milestone
        $events[] = [
            'id' => 'milestone-opened-'.$selected->id,
            'kind' => 'record_opened',
            'category' => 'milestone',
            'category_label' => 'Apertura de Historia',
            'code' => $selected->mrn,
            'title' => 'Apertura de Historia Médica Electrónica',
            'subtitle' => 'Identificador único MRN verificado (ISO/TS 22220 · Luhn) y UUID HL7 FHIR generados.',
            'occurred_at' => ($selected->opened_at ?? $selected->created_at)?->toIso8601String(),
            'date_key' => ($selected->opened_at ?? $selected->created_at)?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => ($selected->opened_at ?? $selected->created_at)?->format('H:i') ?? '00:00',
            'episode_id' => null,
            'episode_code' => null,
            'episode_type' => null,
            'triage_level' => null,
            'specialty_name' => null,
            'doctor_name' => $selected->openedBy?->name,
            'ambulatory_name' => null,
            'diagnosis_code' => null,
            'diagnosis_name' => null,
            'subjective' => null,
            'objective' => null,
            'assessment' => $selected->medical_history,
            'plan' => 'Resumen IPS registrado. Grupo sanguíneo: '.($selected->blood_type ?: 'N/D').'.',
            'vitals' => null,
            'lab' => null,
            'appointment_booking' => null,
        ];

        // Sort reverse-chronological by default
        usort($events, static function (array $a, array $b): int {
            return strcmp((string) ($b['occurred_at'] ?? ''), (string) ($a['occurred_at'] ?? ''));
        });

        $latestVitalsActivity = $selected->activities->first(
            static fn (ClinicalActivity $a): bool => ! empty($a->vitals)
        );

        $episodesSummary = $selected->episodes->map(static fn (ClinicalEpisode $ep): array => [
            'id' => $ep->id,
            'episode_code' => $ep->episode_code,
            'episode_type' => $ep->episode_type->value,
            'episode_type_label' => $ep->episode_type->label(),
            'status' => $ep->status->value,
            'status_label' => $ep->status->label(),
            'triage_level' => $ep->triage_level,
            'chief_complaint' => $ep->chief_complaint,
            'primary_diagnosis_code' => $ep->primary_diagnosis_code,
            'primary_diagnosis_name' => $ep->primary_diagnosis_name,
            'specialty_name' => $ep->specialty?->name,
            'doctor_name' => $ep->attendingDoctor?->user?->name,
            'opened_at' => $ep->opened_at?->toIso8601String(),
            'closed_at' => $ep->closed_at?->toIso8601String(),
            'activities_count' => (int) ($ep->activities_count ?? 0),
        ])->values()->all();

        return [
            'patients' => $patientOptions,
            'selectedRecord' => [
                'id' => $selected->id,
                'mrn' => $selected->mrn,
                'mrn_verified' => MrnGenerator::verify($selected->mrn),
                'fhir_uuid' => $selected->fhir_uuid,
                'status' => $selected->status,
                'blood_type' => $selected->blood_type,
                'allergies' => $selected->allergies ?? [],
                'chronic_medications' => $selected->chronic_medications ?? [],
                'medical_history' => $selected->medical_history,
                'emergency_contact_name' => $selected->emergency_contact_name,
                'emergency_contact_phone' => $selected->emergency_contact_phone,
                'opened_at' => $selected->opened_at?->toIso8601String(),
                'patient' => [
                    'name' => $selected->patient?->name ?? 'Paciente',
                    'email' => $selected->patient?->email,
                    'dni' => $dniFormatted,
                    'age' => $profile?->birth_date?->age,
                    'gender' => $profile?->gender?->label(),
                    'phone' => $profile?->phone_mobile,
                ],
                'latest_vitals' => $latestVitalsActivity?->vitals,
                'latest_vitals_at' => $latestVitalsActivity?->occurred_at?->toIso8601String(),
            ],
            'episodes' => $episodesSummary,
            'events' => $events,
            'stats' => [
                'totalEvents' => count($events),
                'emergencies' => $selected->activities
                    ->where('activity_type', ClinicalActivityType::EmergencyAttention)
                    ->count(),
                'consultations' => $selected->activities
                    ->whereIn('activity_type', [
                        ClinicalActivityType::PlannedConsultation,
                        ClinicalActivityType::EpisodeFollowup,
                    ])
                    ->count(),
                'labs' => $selected->activities
                    ->where('activity_type', ClinicalActivityType::LabExam)
                    ->count(),
                'referrals' => $selected->activities
                    ->where('activity_type', ClinicalActivityType::SpecialistReferral)
                    ->count(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapActivityEvent(ClinicalActivity $act): array
    {
        $category = match ($act->activity_type) {
            ClinicalActivityType::EmergencyAttention => 'emergency',
            ClinicalActivityType::PlannedConsultation, ClinicalActivityType::EpisodeFollowup => 'consultation',
            ClinicalActivityType::LabExam => 'lab',
            ClinicalActivityType::SpecialistReferral => 'referral',
        };

        /** @var Carbon|null $at */
        $at = $act->occurred_at ?? $act->created_at;

        return [
            'id' => 'act-'.$act->id,
            'kind' => $act->activity_type->value,
            'category' => $category,
            'category_label' => $act->activity_type->label(),
            'code' => $act->activity_code,
            'title' => $act->title,
            'subtitle' => $act->episode
                ? sprintf(
                    '%s %s%s',
                    $act->episode->episode_type === ClinicalEpisodeType::Emergency ? 'Emergencia' : 'Episodio',
                    $act->episode->episode_code,
                    $act->episode->triage_level ? ' · Triaje '.$act->episode->triage_level : ''
                )
                : 'Actividad clínica registrada en historia',
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'episode_id' => $act->clinical_episode_id,
            'episode_code' => $act->episode?->episode_code,
            'episode_type' => $act->episode?->episode_type?->value,
            'triage_level' => $act->episode?->triage_level,
            'specialty_name' => $act->specialty?->name,
            'doctor_name' => $act->doctor?->user?->name ?? $act->performedBy?->name,
            'ambulatory_name' => $act->ambulatory?->name,
            'diagnosis_code' => $act->diagnosis_code,
            'diagnosis_name' => $act->diagnosis_name,
            'subjective' => $act->subjective,
            'objective' => $act->objective,
            'assessment' => $act->assessment,
            'plan' => $act->plan,
            'vitals' => $act->vitals,
            'lab' => $act->activity_type === ClinicalActivityType::LabExam ? [
                'test_name' => $act->lab_test_name,
                'result_summary' => $act->lab_result_summary,
                'reference_range' => $act->lab_reference_range,
                'flag' => $act->lab_flag ?? 'normal',
            ] : null,
            'appointment_booking' => $act->appointmentBooking ? [
                'code' => $act->appointmentBooking->code,
                'specialty_name' => $act->appointmentBooking->specialty_name,
                'doctor_name' => $act->appointmentBooking->doctor_name,
                'outpatient_center' => $act->appointmentBooking->outpatient_center,
                'appointment_date' => $act->appointmentBooking->appointment_date?->format('Y-m-d'),
                'appointment_time' => $act->appointmentBooking->appointment_time,
                'status' => $act->appointmentBooking->status,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapEpisodeClosedMilestone(ClinicalEpisode $ep): array
    {
        return [
            'id' => 'ep-closed-'.$ep->id,
            'kind' => 'episode_resolved',
            'category' => 'milestone',
            'category_label' => 'Alta / Epicrisis de Episodio',
            'code' => $ep->episode_code,
            'title' => 'Cierre y Alta del Episodio '.$ep->episode_code,
            'subtitle' => $ep->chief_complaint,
            'occurred_at' => $ep->closed_at?->toIso8601String(),
            'date_key' => $ep->closed_at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $ep->closed_at?->format('H:i') ?? '00:00',
            'episode_id' => $ep->id,
            'episode_code' => $ep->episode_code,
            'episode_type' => $ep->episode_type->value,
            'triage_level' => $ep->triage_level,
            'specialty_name' => $ep->specialty?->name,
            'doctor_name' => $ep->attendingDoctor?->user?->name,
            'ambulatory_name' => $ep->ambulatory?->name,
            'diagnosis_code' => $ep->primary_diagnosis_code,
            'diagnosis_name' => $ep->primary_diagnosis_name,
            'subjective' => null,
            'objective' => null,
            'assessment' => $ep->discharge_summary,
            'plan' => null,
            'vitals' => null,
            'lab' => null,
            'appointment_booking' => null,
        ];
    }
}
