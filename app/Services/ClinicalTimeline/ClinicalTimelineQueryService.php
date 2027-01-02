<?php

declare(strict_types=1);

namespace App\Services\ClinicalTimeline;

use App\Contracts\ClinicalTimelineQueryServiceInterface;
use App\Contracts\PatientRelativeServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\DiagnosticOrderStatus;
use App\Models\AppointmentBooking;
use App\Models\ClinicalAddendum;
use App\Models\ClinicalEpisode;
use App\Models\ClinicalNote;
use App\Models\ClinicalProcedure;
use App\Models\DiagnosticReport;
use App\Models\Doctor;
use App\Models\HospitalAdmission;
use App\Models\MedicalHistory;
use App\Models\MedicalRecord;
use App\Models\MedicalSpecialty;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\Prescription;
use App\Models\Role;
use App\Models\User;
use App\Models\VitalSign;
use App\Policies\ClinicalEventPolicy;
use App\Support\MrnGenerator;
use App\Support\RichTextSanitizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class ClinicalTimelineQueryService implements ClinicalTimelineQueryServiceInterface
{
    public function __construct(
        protected PatientRelativeServiceInterface $relativeService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getTimelinePayload(User $actor, ?int $recordId = null, array $filters = []): array
    {
        $roleView = $this->resolveRoleView($actor);
        $isPatientView = $roleView === 'patient';
        $allowedPatientUserIds = null;

        if ($isPatientView) {
            $beneficiaries = $this->relativeService->listEligibleBeneficiariesForBooking($actor);
            $allowedPatientUserIds = array_values(array_unique(array_merge(
                [$actor->id],
                array_map(static fn (array $b): int => (int) $b['userId'], $beneficiaries),
            )));

            // Anti-IDOR enforcement: abort 403 if requesting an unauthorized record
            if ($recordId !== null) {
                $targetRecord = MedicalRecord::query()->find($recordId);
                if ($targetRecord === null || ! in_array((int) $targetRecord->patient_user_id, $allowedPatientUserIds, true)) {
                    abort(403, 'No tienes autorización para consultar esta historia médica.');
                }
            }

            $allRecords = MedicalRecord::query()
                ->whereIn('patient_user_id', $allowedPatientUserIds)
                ->with(['patient.usersProfile'])
                ->withCount(['episodes', 'activities'])
                ->orderByRaw('CASE WHEN patient_user_id = ? THEN 0 ELSE 1 END', [$actor->id])
                ->latest('opened_at')
                ->get();
        } else {
            $allRecords = MedicalRecord::query()
                ->with(['patient.usersProfile'])
                ->withCount(['episodes', 'activities'])
                ->latest('opened_at')
                ->limit(30)
                ->get();

            if ($recordId !== null && $allRecords->firstWhere('id', $recordId) === null) {
                $explicit = MedicalRecord::query()
                    ->with(['patient.usersProfile'])
                    ->withCount(['episodes', 'activities'])
                    ->find($recordId);

                if ($explicit !== null) {
                    $allRecords->prepend($explicit);
                }
            }
        }

        $patientOptions = $allRecords->map(function (MedicalRecord $rec) use ($actor): array {
            $profile = $rec->patient?->usersProfile?->first();
            $dni = $profile
                ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
                : null;

            return [
                'id' => $rec->id,
                'mrn' => $rec->mrn,
                'patient_name' => $rec->patient?->name ?? 'Paciente',
                'is_self' => (int) $rec->patient_user_id === (int) $actor->id,
                'dni' => $dni,
                'blood_type' => $rec->blood_type,
                'status' => $rec->status,
                'episodes_count' => (int) ($rec->episodes_count ?? 0),
                'activities_count' => (int) ($rec->activities_count ?? 0),
            ];
        })->values()->all();

        $emptyStats = [
            'totalEvents' => 0,
            'activeAppointments' => 0,
            'history' => 0,
            'vitals' => 0,
            'consultations' => 0,
            'prescriptions' => 0,
            'diagnostics' => 0,
            'admissionsProcedures' => 0,
            'pendingValidations' => 0,
        ];

        $catalogs = $this->loadCatalogs($isPatientView);

        if ($allRecords->isEmpty()) {
            return [
                'roleView' => $roleView,
                'capabilities' => $this->buildCapabilities($actor, null, $roleView),
                'patients' => $patientOptions,
                'selectedRecord' => null,
                'activeAppointments' => [],
                'episodes' => [],
                'events' => [],
                'stats' => $emptyStats,
                'filters' => $this->normalizeFilters($filters),
                'catalogs' => $catalogs,
            ];
        }

        /** @var MedicalRecord $selected */
        $selected = $recordId !== null
            ? ($allRecords->firstWhere('id', $recordId) ?? $allRecords->first())
            : $allRecords->first();

        $selected->load([
            'patient.usersProfile',
            'openedBy:id,name',
            'structuredAllergies' => fn ($q) => $q->where('clinical_status', 'active')->latest('recorded_at'),
            'conditions' => fn ($q) => $q->where('clinical_status', 'active')->orderByDesc('is_pinned_alert')->latest('id'),
            'episodes' => fn ($q) => $q->with([
                'specialty:id,name',
                'attendingDoctor.user:id,name',
                'ambulatory:id,name',
            ])->latest('opened_at'),
        ]);

        $events = [];

        // 1. Medical Histories
        $histories = $this->queryHistories($selected, $roleView);
        foreach ($histories as $history) {
            $events[] = $this->mapHistoryEvent($history, $actor, $selected);
        }

        // 2. Vital Signs & Triage
        $vitalsList = $this->queryVitalSigns($selected, $roleView);
        foreach ($vitalsList as $vital) {
            $events[] = $this->mapVitalSignsEvent($vital, $actor, $selected);
        }

        // 3. Clinical Notes (SOAP, Nursing, MAR, Preconsultation, Emergency)
        $notes = $this->queryClinicalNotes($selected, $actor, $roleView);
        foreach ($notes as $note) {
            $events[] = $this->mapClinicalNoteEvent($note, $actor, $selected);
        }

        // 4. Prescriptions
        $prescriptions = $this->queryPrescriptions($selected, $actor, $roleView);
        foreach ($prescriptions as $rx) {
            $events[] = $this->mapPrescriptionEvent($rx, $actor, $selected);
        }

        // 5. Diagnostic Reports / Lab Orders
        $diagnostics = $this->queryDiagnosticReports($selected, $actor, $roleView);
        foreach ($diagnostics as $diag) {
            $events[] = $this->mapDiagnosticReportEvent($diag, $actor, $selected);
        }

        // 6. Hospital Admissions & Clinical Procedures
        $admissions = $this->queryHospitalAdmissions($selected, $actor, $roleView);
        foreach ($admissions as $adm) {
            $events[] = $this->mapAdmissionEvent($adm, $actor, $selected);
        }

        $procedures = $this->queryClinicalProcedures($selected, $actor, $roleView);
        foreach ($procedures as $proc) {
            $events[] = $this->mapProcedureEvent($proc, $actor, $selected);
        }

        // 7. Milestones (Episode Closures & Record Opening)
        foreach ($selected->episodes as $ep) {
            if ($ep->closed_at !== null) {
                $events[] = $this->mapEpisodeClosedMilestone($ep);
            }
        }
        $events[] = $this->mapRecordOpenedMilestone($selected);

        // 8. Active Appointments (scoped strictly to the selected patient)
        $activeBookings = $this->queryActiveAppointments($selected);
        $activeAppointments = [];
        foreach ($activeBookings as $booking) {
            $activeAppointments[] = $this->mapActiveAppointmentSummary($booking, $actor, $isPatientView);
            $events[] = $this->mapActiveAppointmentEvent($booking, $actor, $isPatientView);
        }

        // Compute stats BEFORE user category/date filters so filter pills show full counts
        $stats = [
            'totalEvents' => count($events),
            'activeAppointments' => count($activeBookings),
            'history' => count($histories),
            'vitals' => count($vitalsList),
            'consultations' => count($notes),
            'prescriptions' => count($prescriptions),
            'diagnostics' => count($diagnostics),
            'admissionsProcedures' => count($admissions) + count($procedures),
            'pendingValidations' => $diagnostics
                ->where('source', 'patient_contributed')
                ->where('validation_status.value', 'pending_validation')
                ->count(),
        ];

        // Sort reverse-chronological
        usort($events, static fn (array $a, array $b): int => strcmp((string) ($b['occurred_at'] ?? ''), (string) ($a['occurred_at'] ?? '')));

        $profile = $selected->patient?->usersProfile?->first();
        $dniFormatted = $profile
            ? trim(($profile->nacionality?->value ? $profile->nacionality->value.'-' : '').$profile->dni)
            : null;

        /** @var VitalSign|null $latestVital */
        $latestVital = $vitalsList->first();

        $allergies = $selected->structuredAllergies->map(static fn (PatientAllergy $a): array => [
            'id' => $a->id,
            'substance' => $a->substance,
            'category' => $a->category,
            'criticality' => $a->criticality,
            'reaction' => $a->reaction,
            'clinical_status' => $a->clinical_status,
            'recorded_at' => $a->recorded_at?->toIso8601String(),
        ])->values()->all();

        $conditions = $selected->conditions->map(static fn (PatientCondition $c): array => [
            'id' => $c->id,
            'coding_system' => $c->coding_system,
            'code' => $c->code,
            'display_name' => $c->display_name,
            'category' => $c->category,
            'severity' => $c->severity,
            'clinical_status' => $c->clinical_status,
            'is_pinned_alert' => (bool) $c->is_pinned_alert,
            'onset_date' => $c->onset_date?->format('Y-m-d'),
            'notes' => $c->notes,
        ])->values()->all();

        $episodesSummary = $selected->episodes->map(static fn (ClinicalEpisode $ep): array => [
            'id' => $ep->id,
            'episode_code' => $ep->episode_code,
            'episode_type' => $ep->episode_type->value,
            'episode_type_label' => $ep->episode_type->label(),
            'modality' => $ep->modality,
            'status' => $ep->status->value,
            'status_label' => $ep->status->label(),
            'encounter_status' => $ep->encounter_status,
            'triage_level' => $ep->triage_level,
            'chief_complaint' => $ep->chief_complaint,
            'primary_diagnosis_code' => $ep->primary_diagnosis_code,
            'primary_diagnosis_name' => $ep->primary_diagnosis_name,
            'specialty_name' => $ep->specialty?->name,
            'doctor_name' => $ep->attendingDoctor?->user?->name,
            'opened_at' => $ep->opened_at?->toIso8601String(),
            'closed_at' => $ep->closed_at?->toIso8601String(),
        ])->values()->all();

        return [
            'roleView' => $roleView,
            'capabilities' => $this->buildCapabilities($actor, $selected, $roleView),
            'patients' => $patientOptions,
            'selectedRecord' => [
                'id' => $selected->id,
                'mrn' => $selected->mrn,
                'mrn_verified' => MrnGenerator::verify($selected->mrn),
                'fhir_uuid' => $selected->fhir_uuid,
                'status' => $selected->status,
                'blood_type' => $selected->blood_type,
                'allergies' => $selected->allergies ?? [],
                'structured_allergies' => $allergies,
                'conditions' => $conditions,
                'chronic_medications' => $selected->chronic_medications ?? [],
                'medical_history' => $selected->medical_history,
                'emergency_contact_name' => $selected->emergency_contact_name,
                'emergency_contact_phone' => $selected->emergency_contact_phone,
                'opened_at' => $selected->opened_at?->toIso8601String(),
                'patient' => [
                    'id' => $selected->patient?->id,
                    'name' => $selected->patient?->name ?? 'Paciente',
                    'email' => $selected->patient?->email,
                    'dni' => $dniFormatted,
                    'age' => $profile?->birth_date?->age,
                    'gender' => $profile?->gender?->label(),
                    'phone' => $profile?->phone_mobile,
                ],
                'latest_vitals' => $latestVital ? [
                    'blood_pressure' => ($latestVital->systolic_bp && $latestVital->diastolic_bp)
                        ? "{$latestVital->systolic_bp}/{$latestVital->diastolic_bp}"
                        : null,
                    'heart_rate' => $latestVital->heart_rate,
                    'respiratory_rate' => $latestVital->respiratory_rate,
                    'temperature_c' => $latestVital->temperature_c,
                    'spo2' => $latestVital->spo2,
                    'weight_kg' => $latestVital->weight_kg,
                    'height_cm' => $latestVital->height_cm,
                    'bmi' => $latestVital->bmi,
                    'glucose_mg_dl' => $latestVital->glucose_mg_dl,
                ] : null,
                'latest_vitals_at' => $latestVital?->measured_at?->toIso8601String(),
            ],
            'activeAppointments' => $activeAppointments,
            'episodes' => $episodesSummary,
            'events' => $events,
            'stats' => $stats,
            'filters' => $this->normalizeFilters($filters),
            'catalogs' => $catalogs,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function searchPatients(User $actor, string $query): array
    {
        $roleView = $this->resolveRoleView($actor);
        if ($roleView === 'patient') {
            return [];
        }

        $term = trim($query);
        $builder = MedicalRecord::query()
            ->with(['patient.usersProfile'])
            ->withCount(['episodes', 'activities'])
            ->latest('opened_at');

        if ($term !== '') {
            $like = '%'.mb_strtolower($term).'%';
            $builder->where(static function (Builder $sub) use ($like): void {
                $sub->whereRaw('LOWER(mrn) LIKE ?', [$like])
                    ->orWhereHas('patient', static function (Builder $pq) use ($like): void {
                        $pq->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(COALESCE(email, \'\')) LIKE ?', [$like])
                            ->orWhereHas('usersProfile', static fn (Builder $profQ) => $profQ->whereRaw('LOWER(dni) LIKE ?', [$like]));
                    });
            });
        }

        return $builder->limit(25)->get()->map(static function (MedicalRecord $rec): array {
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
            ];
        })->values()->all();
    }

    /**
     * @return Collection<int, AppointmentBooking>
     */
    private function queryActiveAppointments(MedicalRecord $record): Collection
    {
        return AppointmentBooking::query()
            ->where('patient_user_id', $record->patient_user_id)
            ->whereIn('status', AppointmentBookingStatus::activeValues())
            ->with([
                'healthCenter:id,name',
                'ambulatory:id,name',
                'appointmentSlot:id,consulting_room,start_time,end_time',
                'doctor:id,user_id',
                'doctor.user:id,name',
                'specialty:id,name',
                'clinicalEpisode:id,episode_code,modality',
            ])
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{
     *     modality: AppointmentModality,
     *     statusEnum: AppointmentBookingStatus,
     *     specialtyName: string,
     *     doctorName: string|null,
     *     location: string|null,
     *     consultationReason: string|null,
     *     occurredAt: Carbon,
     *     dateTimeLabel: string,
     *     timeLabel: string,
     *     canJoinVideoRoom: bool,
     *     videoRoomUrl: string|null,
     *     dashboardUrl: string|null,
     * }
     */
    private function resolveBookingDisplayData(AppointmentBooking $booking, User $actor, bool $isPatientView): array
    {
        $modality = $booking->appointment_modality ?? AppointmentModality::InPerson;
        $statusEnum = $booking->statusEnum();

        $specialtyName = $this->cleanClinicalText($booking->specialty_name)
            ?? $this->cleanClinicalText($booking->specialty?->name)
            ?? 'Consulta General';

        $doctorName = $this->cleanClinicalText($booking->doctor_name)
            ?? $this->cleanClinicalText($booking->doctor?->user?->name);

        if ($modality === AppointmentModality::Video) {
            $location = null;
        } else {
            $centerName = $this->cleanClinicalText($booking->outpatient_center)
                ?? $this->cleanClinicalText($booking->ambulatory?->name)
                ?? $this->cleanClinicalText($booking->healthCenter?->name);
            $consultingRoom = $this->cleanClinicalText($booking->appointmentSlot?->consulting_room);

            $location = match (true) {
                $centerName !== null && $consultingRoom !== null => "{$centerName} · {$consultingRoom}",
                $centerName !== null => $centerName,
                $consultingRoom !== null => $consultingRoom,
                default => null,
            };
        }

        $consultationReason = $this->cleanClinicalText($booking->consultation_reason);

        $rawTime = $this->cleanClinicalText($booking->appointment_time);
        if ($booking->appointment_date !== null) {
            $occurredAt = $booking->appointment_date->copy();
            if ($rawTime !== null && preg_match('/^(\d{1,2}):(\d{2})/', $rawTime, $matches) === 1) {
                $occurredAt->setTime((int) $matches[1], (int) $matches[2]);
            }
        } else {
            $occurredAt = ($booking->created_at ?? now())->copy();
        }

        $localized = $occurredAt->copy()->locale('es');
        $datePart = mb_convert_case($localized->isoFormat('DD MMM YYYY'), MB_CASE_TITLE, 'UTF-8');
        $datePart = str_replace('.', '', $datePart);
        $timeLabel = $rawTime !== null ? $occurredAt->format('H:i') : '00:00';
        $dateTimeLabel = $rawTime !== null ? "{$datePart} · {$occurredAt->format('h:i A')}" : $datePart;

        $activeRoleSlug = $this->resolveActiveRoleSlug($actor);
        $canJoinVideoRoom = $isPatientView && $booking->isVideoRoomJoinable();
        $videoRoomUrl = $canJoinVideoRoom
            ? route('patient-dashboard.appointments.video-room', [
                'role' => $activeRoleSlug,
                'booking' => $booking->id,
            ], false)
            : null;
        $dashboardUrl = $isPatientView
            ? route('patient-dashboard.index', ['role' => $activeRoleSlug], false)
            : null;

        return [
            'modality' => $modality,
            'statusEnum' => $statusEnum,
            'specialtyName' => $specialtyName,
            'doctorName' => $doctorName,
            'location' => $location,
            'consultationReason' => $consultationReason,
            'occurredAt' => $occurredAt,
            'dateTimeLabel' => $dateTimeLabel,
            'timeLabel' => $timeLabel,
            'canJoinVideoRoom' => $canJoinVideoRoom,
            'videoRoomUrl' => $videoRoomUrl,
            'dashboardUrl' => $dashboardUrl,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapActiveAppointmentSummary(AppointmentBooking $booking, User $actor, bool $isPatientView): array
    {
        $data = $this->resolveBookingDisplayData($booking, $actor, $isPatientView);
        $modality = $data['modality'];
        $statusEnum = $data['statusEnum'];

        return [
            'id' => $booking->id,
            'event_id' => 'appointment-'.$booking->id,
            'code' => (string) $booking->code,
            'modality' => $modality->value,
            'modality_label' => $modality->shortLabel(),
            'status' => $statusEnum->value,
            'status_label' => $statusEnum->label(),
            'status_tone' => $statusEnum->badgeTone(),
            'specialty_id' => $booking->medical_specialty_id,
            'specialty_name' => $data['specialtyName'],
            'doctor_name' => $data['doctorName'],
            'location' => $data['location'],
            'appointment_date' => $booking->appointment_date?->toDateString(),
            'appointment_time' => $this->cleanClinicalText($booking->appointment_time),
            'date_time_label' => $data['dateTimeLabel'],
            'consultation_reason' => $data['consultationReason'],
            'episode_id' => $booking->clinical_episode_id,
            'episode_code' => $booking->clinicalEpisode?->episode_code,
            'can_join_video_room' => $data['canJoinVideoRoom'],
            'video_room_url' => $data['videoRoomUrl'],
            'dashboard_url' => $data['dashboardUrl'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapActiveAppointmentEvent(AppointmentBooking $booking, User $actor, bool $isPatientView): array
    {
        $data = $this->resolveBookingDisplayData($booking, $actor, $isPatientView);
        $modality = $data['modality'];
        $statusEnum = $data['statusEnum'];
        $specialtyName = $data['specialtyName'];

        $title = match ($modality) {
            AppointmentModality::Video => "Videoconsulta · {$specialtyName}",
            AppointmentModality::Laboratory => "Laboratorio · {$specialtyName}",
            AppointmentModality::InPerson => "Consulta Médica · {$specialtyName}",
        };

        $subtitle = implode(' · ', array_filter([
            $data['doctorName'],
            $data['location'],
            $booking->clinicalEpisode?->episode_code,
        ]));

        return [
            'id' => 'appointment-'.$booking->id,
            'entity_type' => 'appointment_booking',
            'entity_id' => $booking->id,
            'category' => 'appointment',
            'category_label' => 'Cita Activa · '.$modality->shortLabel(),
            'code' => (string) $booking->code,
            'title' => $title,
            'subtitle' => $subtitle,
            'occurred_at' => $data['occurredAt']->toIso8601String(),
            'date_key' => $data['occurredAt']->format('Y-m-d'),
            'time_label' => $data['timeLabel'],
            'status' => $statusEnum->value,
            'status_label' => $statusEnum->label(),
            'visibility' => 'patient_visible',
            'is_immutable' => false,
            'can_sign' => false,
            'can_amend' => false,
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => null,
            'signed_by_name' => null,
            'signature_hash_short' => null,
            'author_name' => $data['doctorName'],
            'author_role' => null,
            'specialty_id' => $booking->medical_specialty_id,
            'specialty_name' => $specialtyName,
            'episode_id' => $booking->clinical_episode_id,
            'episode_code' => $booking->clinicalEpisode?->episode_code,
            'encounter_modality' => $booking->clinicalEpisode?->modality ?? $modality->value,
            'payload' => [
                'modality' => $modality->value,
                'modality_label' => $modality->shortLabel(),
                'status_tone' => $statusEnum->badgeTone(),
                'appointment_date' => $booking->appointment_date?->toDateString(),
                'appointment_time' => $this->cleanClinicalText($booking->appointment_time),
                'date_time_label' => $data['dateTimeLabel'],
                'doctor_name' => $data['doctorName'],
                'location' => $data['location'],
                'consultation_reason' => $data['consultationReason'],
                'can_join_video_room' => $data['canJoinVideoRoom'],
                'video_room_url' => $data['videoRoomUrl'],
                'dashboard_url' => $data['dashboardUrl'],
            ],
            'addenda' => [],
        ];
    }

    private function cleanClinicalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $plain = RichTextSanitizer::toPlainText($value);

        return $plain !== '' ? $plain : null;
    }

    /**
     * @return Collection<int, MedicalHistory>
     */
    private function queryHistories(MedicalRecord $record, string $roleView): Collection
    {
        $query = MedicalHistory::query()
            ->where('medical_record_id', $record->id)
            ->with(['author:id,name', 'signedBy:id,name', 'episode:id,episode_code,modality', 'addenda.author:id,name'])
            ->latest('occurred_at');

        if ($roleView === 'patient') {
            $query->whereIn('status', [ClinicalRecordStatus::Signed->value, ClinicalRecordStatus::Amended->value])
                ->where('visibility', ClinicalVisibility::PatientVisible->value);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, VitalSign>
     */
    private function queryVitalSigns(MedicalRecord $record, string $roleView): Collection
    {
        $query = VitalSign::query()
            ->where('medical_record_id', $record->id)
            ->with(['author:id,name', 'signedBy:id,name', 'episode:id,episode_code,modality', 'addenda.author:id,name'])
            ->latest('measured_at');

        if ($roleView === 'patient') {
            $query->whereIn('status', [ClinicalRecordStatus::Signed->value, ClinicalRecordStatus::Amended->value])
                ->where('visibility', ClinicalVisibility::PatientVisible->value);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, ClinicalNote>
     */
    private function queryClinicalNotes(MedicalRecord $record, User $actor, string $roleView): Collection
    {
        $query = ClinicalNote::query()
            ->where('medical_record_id', $record->id)
            ->with([
                'author:id,name',
                'signedBy:id,name',
                'specialty:id,name',
                'doctor.user:id,name',
                'ambulatory:id,name',
                'episode:id,episode_code,modality',
                'addenda.author:id,name',
            ])
            ->latest('occurred_at');

        if ($roleView === 'patient') {
            $query->whereIn('status', [ClinicalRecordStatus::Signed->value, ClinicalRecordStatus::Amended->value])
                ->where('visibility', ClinicalVisibility::PatientVisible->value)
                ->where('note_type', '!=', ClinicalNoteType::PreconsultationCheck->value);
        } elseif ($roleView === 'nursing') {
            $query->where(static function (Builder $sub) use ($actor): void {
                $sub->whereIn('status', [ClinicalRecordStatus::Signed->value, ClinicalRecordStatus::Amended->value])
                    ->orWhere('author_user_id', $actor->id);
            });
        } elseif ($roleView === 'doctor') {
            $query->where(static function (Builder $sub) use ($actor): void {
                $sub->where('status', '!=', ClinicalRecordStatus::Draft->value)
                    ->orWhere('author_user_id', $actor->id);
            });
        }

        return $query->get();
    }

    /**
     * @return Collection<int, Prescription>
     */
    private function queryPrescriptions(MedicalRecord $record, User $actor, string $roleView): Collection
    {
        $query = Prescription::query()
            ->where('medical_record_id', $record->id)
            ->with([
                'items',
                'author:id,name',
                'signedBy:id,name',
                'doctor.user:id,name',
                'specialty:id,name',
                'episode:id,episode_code,modality',
                'addenda.author:id,name',
            ])
            ->latest('issued_at');

        if ($roleView === 'patient' || $roleView === 'nursing') {
            $query->whereIn('status', [ClinicalRecordStatus::Signed->value, ClinicalRecordStatus::Amended->value]);
        } elseif ($roleView === 'doctor') {
            $query->where(static function (Builder $sub) use ($actor): void {
                $sub->where('status', '!=', ClinicalRecordStatus::Draft->value)
                    ->orWhere('author_user_id', $actor->id);
            });
        }

        return $query->get();
    }

    /**
     * @return Collection<int, DiagnosticReport>
     */
    private function queryDiagnosticReports(MedicalRecord $record, User $actor, string $roleView): Collection
    {
        $query = DiagnosticReport::query()
            ->where('medical_record_id', $record->id)
            ->with([
                'author:id,name',
                'signedBy:id,name',
                'validatedBy:id,name',
                'orderedByDoctor.user:id,name',
                'specialty:id,name',
                'patientDocument:id,original_name,mime_type,size_bytes',
                'episode:id,episode_code,modality',
                'addenda.author:id,name',
            ])
            ->latest('occurred_at');

        if ($roleView === 'patient') {
            $query->where(static function (Builder $sub): void {
                $sub->where('source', 'patient_contributed')
                    ->orWhere(static function (Builder $inst): void {
                        $inst->whereIn('order_status', [DiagnosticOrderStatus::Final->value, DiagnosticOrderStatus::Amended->value])
                            ->whereNotNull('released_to_patient_at');
                    });
            });
        }

        return $query->get();
    }

    /**
     * @return Collection<int, HospitalAdmission>
     */
    private function queryHospitalAdmissions(MedicalRecord $record, User $actor, string $roleView): Collection
    {
        $query = HospitalAdmission::query()
            ->where('medical_record_id', $record->id)
            ->with([
                'author:id,name',
                'signedBy:id,name',
                'attendingDoctor.user:id,name',
                'specialty:id,name',
                'ambulatory:id,name',
                'episode:id,episode_code,modality',
                'addenda.author:id,name',
            ])
            ->latest('admitted_at');

        if ($roleView === 'patient' || $roleView === 'nursing') {
            $query->whereIn('status', [ClinicalRecordStatus::Signed->value, ClinicalRecordStatus::Amended->value]);
        }

        return $query->get();
    }

    /**
     * @return Collection<int, ClinicalProcedure>
     */
    private function queryClinicalProcedures(MedicalRecord $record, User $actor, string $roleView): Collection
    {
        $query = ClinicalProcedure::query()
            ->where('medical_record_id', $record->id)
            ->with([
                'author:id,name',
                'signedBy:id,name',
                'surgeonDoctor.user:id,name',
                'specialty:id,name',
                'episode:id,episode_code,modality',
                'addenda.author:id,name',
            ])
            ->latest('performed_at');

        if ($roleView === 'patient' || $roleView === 'nursing') {
            $query->whereIn('status', [ClinicalRecordStatus::Signed->value, ClinicalRecordStatus::Amended->value]);
        }

        return $query->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapHistoryEvent(MedicalHistory $history, User $actor, MedicalRecord $record): array
    {
        $policy = new ClinicalEventPolicy;
        $at = $history->occurred_at ?? $history->created_at;

        return [
            'id' => 'history-'.$history->id,
            'entity_type' => 'medical_history',
            'entity_id' => $history->id,
            'category' => 'history',
            'category_label' => 'Antecedente · '.$history->category->label(),
            'code' => $history->history_code,
            'title' => $history->title,
            'subtitle' => $history->relative_relationship ? 'Parentesco: '.$history->relative_relationship : $history->category->label(),
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => $history->status->value,
            'status_label' => $history->status->label(),
            'visibility' => $history->visibility->value,
            'is_immutable' => $history->signed_at !== null,
            'can_sign' => false,
            'can_amend' => $policy->createAddendum($actor, $record, $history),
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => $history->signed_at?->toIso8601String(),
            'signed_by_name' => $history->signedBy?->name,
            'signature_hash_short' => $history->signature_hash ? substr($history->signature_hash, 0, 12) : null,
            'author_name' => $history->author?->name,
            'author_role' => $history->author_role_slug,
            'specialty_id' => null,
            'specialty_name' => null,
            'episode_id' => $history->clinical_episode_id,
            'episode_code' => $history->episode?->episode_code,
            'encounter_modality' => $history->episode?->modality,
            'payload' => [
                'category' => $history->category->value,
                'category_label' => $history->category->label(),
                'description' => $history->description,
                'coding_system' => $history->coding_system,
                'code' => $history->code,
                'event_date' => $history->event_date?->format('Y-m-d'),
                'relative_relationship' => $history->relative_relationship,
            ],
            'addenda' => $this->mapAddenda($history->addenda),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapVitalSignsEvent(VitalSign $vital, User $actor, MedicalRecord $record): array
    {
        $policy = new ClinicalEventPolicy;
        $at = $vital->measured_at ?? $vital->created_at;
        $bp = ($vital->systolic_bp && $vital->diastolic_bp)
            ? "{$vital->systolic_bp}/{$vital->diastolic_bp} mmHg"
            : null;

        return [
            'id' => 'vitals-'.$vital->id,
            'entity_type' => 'vital_sign',
            'entity_id' => $vital->id,
            'category' => 'vitals',
            'category_label' => 'Triaje y Signos Vitales',
            'code' => $vital->record_code,
            'title' => $vital->triage_level
                ? "Control de Signos Vitales · Triaje {$vital->triage_level}"
                : 'Control de Signos Vitales',
            'subtitle' => implode(' · ', array_filter([
                $bp ? "PA {$bp}" : null,
                $vital->heart_rate ? "FC {$vital->heart_rate} lpm" : null,
                $vital->spo2 ? "SpO₂ {$vital->spo2}%" : null,
                $vital->temperature_c ? "T° {$vital->temperature_c} °C" : null,
            ])) ?: 'Medición antropométrica y constantes vitales',
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => $vital->status->value,
            'status_label' => $vital->status->label(),
            'visibility' => $vital->visibility->value,
            'is_immutable' => $vital->signed_at !== null,
            'can_sign' => false,
            'can_amend' => $policy->createAddendum($actor, $record, $vital),
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => $vital->signed_at?->toIso8601String(),
            'signed_by_name' => $vital->signedBy?->name,
            'signature_hash_short' => $vital->signature_hash ? substr($vital->signature_hash, 0, 12) : null,
            'author_name' => $vital->author?->name,
            'author_role' => $vital->author_role_slug,
            'specialty_id' => null,
            'specialty_name' => null,
            'episode_id' => $vital->clinical_episode_id,
            'episode_code' => $vital->episode?->episode_code,
            'encounter_modality' => $vital->episode?->modality,
            'payload' => [
                'weight_kg' => $vital->weight_kg,
                'height_cm' => $vital->height_cm,
                'bmi' => $vital->bmi,
                'systolic_bp' => $vital->systolic_bp,
                'diastolic_bp' => $vital->diastolic_bp,
                'heart_rate' => $vital->heart_rate,
                'respiratory_rate' => $vital->respiratory_rate,
                'temperature_c' => $vital->temperature_c,
                'spo2' => $vital->spo2,
                'glucose_mg_dl' => $vital->glucose_mg_dl,
                'pain_scale' => $vital->pain_scale,
                'triage_level' => $vital->triage_level,
                'notes' => $vital->notes,
            ],
            'addenda' => $this->mapAddenda($vital->addenda),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapClinicalNoteEvent(ClinicalNote $note, User $actor, MedicalRecord $record): array
    {
        $policy = new ClinicalEventPolicy;
        $at = $note->occurred_at ?? $note->created_at;

        return [
            'id' => 'note-'.$note->id,
            'entity_type' => 'clinical_note',
            'entity_id' => $note->id,
            'category' => 'consultation',
            'category_label' => $note->note_type->label(),
            'code' => $note->note_code,
            'title' => $note->title,
            'subtitle' => implode(' · ', array_filter([
                $note->specialty?->name,
                $note->doctor?->user?->name ?? $note->author?->name,
                $note->episode?->episode_code,
            ])) ?: $note->note_type->label(),
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => $note->status->value,
            'status_label' => $note->status->label(),
            'visibility' => $note->visibility->value,
            'is_immutable' => $note->signed_at !== null,
            'can_sign' => $policy->signNote($actor, $note),
            'can_amend' => $policy->createAddendum($actor, $record, $note),
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => $note->signed_at?->toIso8601String(),
            'signed_by_name' => $note->signedBy?->name,
            'signature_hash_short' => $note->signature_hash ? substr($note->signature_hash, 0, 12) : null,
            'author_name' => $note->author?->name,
            'author_role' => $note->author_role_slug,
            'specialty_id' => $note->medical_specialty_id,
            'specialty_name' => $note->specialty?->name,
            'episode_id' => $note->clinical_episode_id,
            'episode_code' => $note->episode?->episode_code,
            'encounter_modality' => $note->episode?->modality,
            'payload' => [
                'note_type' => $note->note_type->value,
                'note_type_label' => $note->note_type->label(),
                'subjective' => $note->subjective,
                'objective' => $note->objective,
                'assessment' => $note->assessment,
                'plan' => $note->plan,
                'coding_system' => $note->coding_system,
                'diagnosis_code' => $note->diagnosis_code,
                'diagnosis_name' => $note->diagnosis_name,
                'secondary_diagnoses' => $note->secondary_diagnoses ?? [],
                'structured_payload' => $note->structured_payload,
            ],
            'addenda' => $this->mapAddenda($note->addenda),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapPrescriptionEvent(Prescription $rx, User $actor, MedicalRecord $record): array
    {
        $policy = new ClinicalEventPolicy;
        $at = $rx->issued_at ?? $rx->created_at;
        $itemsCount = $rx->items->count();

        return [
            'id' => 'rx-'.$rx->id,
            'entity_type' => 'prescription',
            'entity_id' => $rx->id,
            'category' => 'prescription',
            'category_label' => 'Récipe e Indicaciones',
            'code' => $rx->prescription_code,
            'title' => "Récipe Médico ({$itemsCount} ".($itemsCount === 1 ? 'medicamento' : 'medicamentos').')',
            'subtitle' => implode(' · ', array_filter([
                $rx->doctor?->user?->name ?? $rx->author?->name,
                $rx->specialty?->name,
                $rx->diagnosis_name,
            ])) ?: 'Prescripción farmacológica',
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => $rx->status->value,
            'status_label' => $rx->status->label(),
            'visibility' => $rx->visibility->value,
            'is_immutable' => $rx->signed_at !== null,
            'can_sign' => $rx->signed_at === null && $policy->createPrescription($actor, $record),
            'can_amend' => $policy->createAddendum($actor, $record, $rx),
            'can_validate' => false,
            'can_release' => false,
            'print_url' => $rx->signed_at !== null
                ? route('clinical-timeline.prescriptions.print', [
                    'role' => $this->resolveActiveRoleSlug($actor),
                    'medicalRecord' => $record->id,
                    'prescription' => $rx->id,
                ], false)
                : null,
            'signed_at' => $rx->signed_at?->toIso8601String(),
            'signed_by_name' => $rx->signedBy?->name,
            'signature_hash_short' => $rx->signature_hash ? substr($rx->signature_hash, 0, 12) : null,
            'author_name' => $rx->author?->name,
            'author_role' => $rx->author_role_slug,
            'specialty_id' => $rx->medical_specialty_id,
            'specialty_name' => $rx->specialty?->name,
            'episode_id' => $rx->clinical_episode_id,
            'episode_code' => $rx->episode?->episode_code,
            'encounter_modality' => $rx->episode?->modality,
            'payload' => [
                'coding_system' => $rx->coding_system,
                'diagnosis_code' => $rx->diagnosis_code,
                'diagnosis_name' => $rx->diagnosis_name,
                'general_instructions' => $rx->general_instructions,
                'valid_until' => $rx->valid_until?->format('Y-m-d'),
                'items' => $rx->items->map(static fn ($item): array => [
                    'id' => $item->id,
                    'medication_name' => $item->medication_name,
                    'active_ingredient' => $item->active_ingredient,
                    'dosage' => $item->dosage,
                    'route' => $item->route,
                    'frequency' => $item->frequency,
                    'duration_days' => $item->duration_days,
                    'quantity' => $item->quantity,
                    'instructions' => $item->instructions,
                    'is_chronic' => (bool) $item->is_chronic,
                ])->values()->all(),
            ],
            'addenda' => $this->mapAddenda($rx->addenda),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapDiagnosticReportEvent(DiagnosticReport $diag, User $actor, MedicalRecord $record): array
    {
        $policy = new ClinicalEventPolicy;
        $at = $diag->occurred_at ?? $diag->created_at;
        $isPatientContributed = $diag->source === 'patient_contributed';

        return [
            'id' => 'diag-'.$diag->id,
            'entity_type' => 'diagnostic_report',
            'entity_id' => $diag->id,
            'category' => 'diagnostic',
            'category_label' => $isPatientContributed
                ? 'Aportado por el paciente'
                : 'Estudio · '.$diag->order_type->label(),
            'code' => $diag->order_code,
            'title' => $diag->test_name,
            'subtitle' => implode(' · ', array_filter([
                $diag->order_status->label(),
                $isPatientContributed ? $diag->validation_status->label() : null,
                $diag->orderedByDoctor?->user?->name,
            ])),
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => $diag->status->value,
            'status_label' => $diag->status->label(),
            'visibility' => $diag->visibility->value,
            'is_immutable' => $diag->signed_at !== null,
            'can_sign' => false,
            'can_amend' => $policy->createAddendum($actor, $record, $diag),
            'can_validate' => $isPatientContributed
                && $diag->validation_status->value === 'pending_validation'
                && $policy->validatePatientStudy($actor, $record),
            'can_release' => $diag->order_status === DiagnosticOrderStatus::Final
                && $diag->released_to_patient_at === null
                && $policy->releaseDiagnostic($actor, $record),
            'print_url' => null,
            'signed_at' => $diag->signed_at?->toIso8601String(),
            'signed_by_name' => $diag->signedBy?->name,
            'signature_hash_short' => $diag->signature_hash ? substr($diag->signature_hash, 0, 12) : null,
            'author_name' => $diag->author?->name,
            'author_role' => $diag->author_role_slug,
            'specialty_id' => $diag->medical_specialty_id,
            'specialty_name' => $diag->specialty?->name,
            'episode_id' => $diag->clinical_episode_id,
            'episode_code' => $diag->episode?->episode_code,
            'encounter_modality' => $diag->episode?->modality,
            'payload' => [
                'order_type' => $diag->order_type->value,
                'order_type_label' => $diag->order_type->label(),
                'order_status' => $diag->order_status->value,
                'order_status_label' => $diag->order_status->label(),
                'result_summary' => $diag->result_summary,
                'reference_range' => $diag->reference_range,
                'abnormal_flag' => $diag->abnormal_flag,
                'clinical_interpretation' => $diag->clinical_interpretation,
                'source' => $diag->source,
                'validation_status' => $diag->validation_status->value,
                'validation_status_label' => $diag->validation_status->label(),
                'validated_by_name' => $diag->validatedBy?->name,
                'validated_at' => $diag->validated_at?->toIso8601String(),
                'validation_notes' => $diag->validation_notes,
                'released_to_patient_at' => $diag->released_to_patient_at?->toIso8601String(),
                'attachment' => $diag->patientDocument ? [
                    'id' => $diag->patientDocument->id,
                    'original_name' => $diag->patientDocument->original_name,
                    'mime_type' => $diag->patientDocument->mime_type,
                    'size_bytes' => $diag->patientDocument->size_bytes,
                    'download_url' => route('clinical-timeline.diagnostics.attachment', [
                        'role' => $this->resolveActiveRoleSlug($actor),
                        'medicalRecord' => $record->id,
                        'diagnosticReport' => $diag->id,
                    ], false),
                ] : null,
            ],
            'addenda' => $this->mapAddenda($diag->addenda),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapAdmissionEvent(HospitalAdmission $adm, User $actor, MedicalRecord $record): array
    {
        $policy = new ClinicalEventPolicy;
        $at = $adm->admitted_at ?? $adm->created_at;

        return [
            'id' => 'admission-'.$adm->id,
            'entity_type' => 'hospital_admission',
            'entity_id' => $adm->id,
            'category' => 'admission_procedure',
            'category_label' => 'Hospitalización / Ingreso',
            'code' => $adm->admission_code,
            'title' => 'Ingreso Hospitalario: '.$adm->admission_diagnosis_name,
            'subtitle' => implode(' · ', array_filter([
                $adm->ward_or_room,
                $adm->attendingDoctor?->user?->name,
                $adm->discharged_at ? 'Alta registrada' : 'Activo / En curso',
            ])),
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => $adm->status->value,
            'status_label' => $adm->status->label(),
            'visibility' => $adm->visibility->value,
            'is_immutable' => $adm->signed_at !== null,
            'can_sign' => $adm->signed_at === null && $policy->createAdmissionOrProcedure($actor, $record),
            'can_amend' => $policy->createAddendum($actor, $record, $adm),
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => $adm->signed_at?->toIso8601String(),
            'signed_by_name' => $adm->signedBy?->name,
            'signature_hash_short' => $adm->signature_hash ? substr($adm->signature_hash, 0, 12) : null,
            'author_name' => $adm->author?->name,
            'author_role' => $adm->author_role_slug,
            'specialty_id' => $adm->medical_specialty_id,
            'specialty_name' => $adm->specialty?->name,
            'episode_id' => $adm->clinical_episode_id,
            'episode_code' => $adm->episode?->episode_code,
            'encounter_modality' => $adm->episode?->modality,
            'payload' => [
                'subkind' => 'admission',
                'ward_or_room' => $adm->ward_or_room,
                'admission_type' => $adm->admission_type,
                'admission_diagnosis_code' => $adm->admission_diagnosis_code,
                'admission_diagnosis_name' => $adm->admission_diagnosis_name,
                'discharge_diagnosis_code' => $adm->discharge_diagnosis_code,
                'discharge_diagnosis_name' => $adm->discharge_diagnosis_name,
                'coding_system' => $adm->coding_system,
                'epicrisis' => $adm->epicrisis,
                'discharge_instructions' => $adm->discharge_instructions,
                'admitted_at' => $adm->admitted_at?->toIso8601String(),
                'discharged_at' => $adm->discharged_at?->toIso8601String(),
            ],
            'addenda' => $this->mapAddenda($adm->addenda),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapProcedureEvent(ClinicalProcedure $proc, User $actor, MedicalRecord $record): array
    {
        $policy = new ClinicalEventPolicy;
        $at = $proc->performed_at ?? $proc->created_at;

        return [
            'id' => 'procedure-'.$proc->id,
            'entity_type' => 'clinical_procedure',
            'entity_id' => $proc->id,
            'category' => 'admission_procedure',
            'category_label' => 'Cirugía / Procedimiento',
            'code' => $proc->procedure_code,
            'title' => $proc->procedure_name,
            'subtitle' => implode(' · ', array_filter([
                $proc->anesthesia_type ? 'Anestesia: '.$proc->anesthesia_type : null,
                $proc->surgeonDoctor?->user?->name,
                $proc->specialty?->name,
            ])),
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => $proc->status->value,
            'status_label' => $proc->status->label(),
            'visibility' => $proc->visibility->value,
            'is_immutable' => $proc->signed_at !== null,
            'can_sign' => $proc->signed_at === null && $policy->createAdmissionOrProcedure($actor, $record),
            'can_amend' => $policy->createAddendum($actor, $record, $proc),
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => $proc->signed_at?->toIso8601String(),
            'signed_by_name' => $proc->signedBy?->name,
            'signature_hash_short' => $proc->signature_hash ? substr($proc->signature_hash, 0, 12) : null,
            'author_name' => $proc->author?->name,
            'author_role' => $proc->author_role_slug,
            'specialty_id' => $proc->medical_specialty_id,
            'specialty_name' => $proc->specialty?->name,
            'episode_id' => $proc->clinical_episode_id,
            'episode_code' => $proc->episode?->episode_code,
            'encounter_modality' => $proc->episode?->modality,
            'payload' => [
                'subkind' => 'procedure',
                'procedure_code_std' => $proc->procedure_code_std,
                'anesthesia_type' => $proc->anesthesia_type,
                'operative_note' => $proc->operative_note,
                'findings' => $proc->findings,
                'complications' => $proc->complications,
                'post_op_instructions' => $proc->post_op_instructions,
                'performed_at' => $proc->performed_at?->toIso8601String(),
            ],
            'addenda' => $this->mapAddenda($proc->addenda),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapEpisodeClosedMilestone(ClinicalEpisode $ep): array
    {
        return [
            'id' => 'ep-closed-'.$ep->id,
            'entity_type' => 'milestone',
            'entity_id' => $ep->id,
            'category' => 'milestone',
            'category_label' => 'Alta / Epicrisis de Episodio',
            'code' => $ep->episode_code,
            'title' => 'Cierre y Alta del Episodio '.$ep->episode_code,
            'subtitle' => $ep->chief_complaint,
            'occurred_at' => $ep->closed_at?->toIso8601String(),
            'date_key' => $ep->closed_at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $ep->closed_at?->format('H:i') ?? '00:00',
            'status' => 'signed',
            'status_label' => 'Cerrado',
            'visibility' => 'patient_visible',
            'is_immutable' => true,
            'can_sign' => false,
            'can_amend' => false,
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => $ep->closed_at?->toIso8601String(),
            'signed_by_name' => $ep->attendingDoctor?->user?->name,
            'signature_hash_short' => null,
            'author_name' => $ep->attendingDoctor?->user?->name,
            'author_role' => null,
            'specialty_id' => $ep->medical_specialty_id,
            'specialty_name' => $ep->specialty?->name,
            'episode_id' => $ep->id,
            'episode_code' => $ep->episode_code,
            'encounter_modality' => $ep->modality,
            'payload' => [
                'description' => $ep->discharge_summary,
                'diagnosis_code' => $ep->primary_diagnosis_code,
                'diagnosis_name' => $ep->primary_diagnosis_name,
            ],
            'addenda' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapRecordOpenedMilestone(MedicalRecord $record): array
    {
        /** @var Carbon|null $at */
        $at = $record->opened_at ?? $record->created_at;

        return [
            'id' => 'milestone-opened-'.$record->id,
            'entity_type' => 'milestone',
            'entity_id' => $record->id,
            'category' => 'milestone',
            'category_label' => 'Apertura de Historia',
            'code' => $record->mrn,
            'title' => 'Apertura de Historia Médica Electrónica',
            'subtitle' => 'Identificador único MRN verificado (ISO/TS 22220 · Luhn) y UUID HL7 FHIR generados.',
            'occurred_at' => $at?->toIso8601String(),
            'date_key' => $at?->format('Y-m-d') ?? now()->format('Y-m-d'),
            'time_label' => $at?->format('H:i') ?? '00:00',
            'status' => 'signed',
            'status_label' => 'Verificado',
            'visibility' => 'patient_visible',
            'is_immutable' => true,
            'can_sign' => false,
            'can_amend' => false,
            'can_validate' => false,
            'can_release' => false,
            'print_url' => null,
            'signed_at' => $at?->toIso8601String(),
            'signed_by_name' => $record->openedBy?->name,
            'signature_hash_short' => null,
            'author_name' => $record->openedBy?->name,
            'author_role' => null,
            'specialty_id' => null,
            'specialty_name' => null,
            'episode_id' => null,
            'episode_code' => null,
            'encounter_modality' => null,
            'payload' => [
                'description' => 'Expediente longitudinal único del paciente. Grupo sanguíneo: '.($record->blood_type ?: 'No registrado').'.',
                'fhir_uuid' => $record->fhir_uuid,
            ],
            'addenda' => [],
        ];
    }

    /**
     * @param  Collection<int, ClinicalAddendum>  $addenda
     * @return list<array<string, mixed>>
     */
    private function mapAddenda(Collection $addenda): array
    {
        return $addenda->map(static fn (ClinicalAddendum $add): array => [
            'id' => $add->id,
            'addendum_code' => $add->addendum_code,
            'reason_type' => $add->reason_type->value,
            'reason_label' => $add->reason_type->label(),
            'content' => $add->content,
            'author_name' => $add->author?->name ?? 'Profesional Clínico',
            'author_role' => $add->author_role_slug,
            'signed_at' => $add->signed_at?->toIso8601String(),
            'signature_hash_short' => substr($add->signature_hash, 0, 12),
        ])->values()->all();
    }

    /**
     * @return array<string, bool|string>
     */
    private function buildCapabilities(User $actor, ?MedicalRecord $record, string $roleView): array
    {
        $policy = new ClinicalEventPolicy;

        return [
            'roleView' => $roleView,
            'canCreateSoapNote' => $record !== null && $policy->createMedicalNote($actor, $record),
            'canCreateNursingNote' => $record !== null && $policy->createNursingNote($actor, $record),
            'canRecordVitals' => $record !== null && $policy->recordVitals($actor, $record),
            'canCreatePrescription' => $record !== null && $policy->createPrescription($actor, $record),
            'canOrderDiagnostic' => $record !== null && $policy->orderDiagnostic($actor, $record),
            'canCollectSample' => $record !== null && $policy->updateDiagnostic($actor, $record),
            'canValidatePatientStudy' => $record !== null && $policy->validatePatientStudy($actor, $record),
            'canCreateAdmissionProcedure' => $record !== null && $policy->createAdmissionOrProcedure($actor, $record),
            'canManageHistory' => $record !== null && $policy->manageHistory($actor, $record),
            'canManageAlerts' => $record !== null && $policy->manageAlerts($actor, $record),
            'canUploadPatientStudy' => $record !== null && $policy->uploadPatientStudy($actor, $record),
            'canCreateAddendum' => $record !== null && $policy->createAddendum($actor, $record),
            'canSearchAllPatients' => $roleView !== 'patient',
        ];
    }

    private function resolveActiveRoleSlug(User $actor): string
    {
        $actor->loadMissing('activeRole');

        return ($actor->activeRole ?? $actor->primaryRole())?->slug ?? Role::SUPERUSER_SLUG;
    }

    private function resolveRoleView(User $actor): string
    {
        $slug = $this->resolveActiveRoleSlug($actor);

        return match ($slug) {
            'paciente' => 'patient',
            'enfermeria' => 'nursing',
            'doctor' => 'doctor',
            Role::SUPERUSER_SLUG => 'doctor',
            default => 'admin',
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function normalizeFilters(array $filters): array
    {
        return [
            'category' => (string) ($filters['category'] ?? 'all'),
            'specialty_id' => isset($filters['specialty_id']) && $filters['specialty_id'] !== '' ? (int) $filters['specialty_id'] : null,
            'date_from' => $filters['date_from'] ?? null,
            'date_to' => $filters['date_to'] ?? null,
            'search' => (string) ($filters['search'] ?? ''),
        ];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function loadCatalogs(bool $isPatientView): array
    {
        $specialties = MedicalSpecialty::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (MedicalSpecialty $s): array => ['id' => $s->id, 'name' => $s->name])
            ->values()
            ->all();

        if ($isPatientView) {
            return [
                'specialties' => $specialties,
                'doctors' => [],
            ];
        }

        $doctors = Doctor::query()
            ->where('is_active', true)
            ->with('user:id,name')
            ->orderBy('id')
            ->get()
            ->filter(static fn (Doctor $d): bool => $d->user !== null)
            ->map(static fn (Doctor $d): array => [
                'id' => $d->id,
                'name' => (string) $d->user->name,
            ])
            ->values()
            ->all();

        return [
            'specialties' => $specialties,
            'doctors' => $doctors,
        ];
    }
}
