<?php

declare(strict_types=1);

namespace App\Services\MedicalConsultation;

use App\Actions\MedicalRecord\EnsurePatientMedicalRecordAction;
use App\Actions\MedicalRecord\ProvisionAppointmentEncounterAction;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\ClinicalEventServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\DiagnosticOrderStatus;
use App\Enums\DiagnosticOrderType;
use App\Models\AppointmentBooking;
use App\Models\ClinicalEpisode;
use App\Models\ClinicalNote;
use App\Models\MedicalRecord;
use App\Models\TelemedicineSession;
use App\Models\User;
use App\Models\VitalSign;
use App\Support\RichTextSanitizer;
use Illuminate\Support\Facades\DB;

class ConsultationEncounterService
{
    private const MONTH_ABBR = [
        1 => 'ENE',
        2 => 'FEB',
        3 => 'MAR',
        4 => 'ABR',
        5 => 'MAY',
        6 => 'JUN',
        7 => 'JUL',
        8 => 'AGO',
        9 => 'SEP',
        10 => 'OCT',
        11 => 'NOV',
        12 => 'DIC',
    ];

    public function __construct(
        protected ClinicalEventServiceInterface $clinicalEventService,
        protected AppointmentLifecycleServiceInterface $lifecycleService,
        protected ProvisionAppointmentEncounterAction $provisionEncounter,
        protected EnsurePatientMedicalRecordAction $ensureMedicalRecord,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function buildHistoricalConsultations(MedicalRecord $record): array
    {
        $record->loadMissing([
            'vitalSigns' => fn ($q) => $q->latest('measured_at')->limit(30),
            'clinicalNotes' => fn ($q) => $q->with(['doctor.user:id,name', 'author:id,name', 'specialty:id,name'])
                ->whereIn('note_type', ClinicalNoteType::medicalValues())
                ->whereIn('status', [
                    ClinicalRecordStatus::Signed->value,
                    ClinicalRecordStatus::Amended->value,
                ])
                ->latest('occurred_at')
                ->limit(20),
        ]);

        $vitalsByBooking = [];
        foreach ($record->vitalSigns as $vital) {
            if ($vital->appointment_booking_id !== null && ! isset($vitalsByBooking[(int) $vital->appointment_booking_id])) {
                $vitalsByBooking[(int) $vital->appointment_booking_id] = $vital;
            }
        }
        $latestVital = $record->vitalSigns->first();

        return $record->clinicalNotes->map(function (ClinicalNote $note) use ($vitalsByBooking, $latestVital): array {
            $at = $note->occurred_at ?? $note->created_at ?? now();
            $monthNum = (int) $at->format('n');
            $vital = ($note->appointment_booking_id !== null && isset($vitalsByBooking[(int) $note->appointment_booking_id]))
                ? $vitalsByBooking[(int) $note->appointment_booking_id]
                : $latestVital;

            $structured = is_array($note->structured_payload) ? $note->structured_payload : [];

            $diags = [];
            if ($note->diagnosis_name || $note->diagnosis_code) {
                $diags[] = [
                    'id' => 'diag-'.$note->id.'-0',
                    'name' => (string) ($note->diagnosis_name ?? $note->diagnosis_code),
                    'code' => (string) ($note->diagnosis_code ?? ''),
                    'desc' => (string) ($note->assessment ?? ''),
                ];
            }

            foreach ($note->secondary_diagnoses ?? [] as $idx => $sec) {
                if (is_array($sec)) {
                    $diags[] = [
                        'id' => 'diag-'.$note->id.'-'.($idx + 1),
                        'name' => (string) ($sec['name'] ?? ''),
                        'code' => (string) ($sec['code'] ?? ''),
                        'desc' => (string) ($sec['desc'] ?? ''),
                    ];
                }
            }

            $motivo = isset($structured['motivo']) && is_string($structured['motivo']) && trim($structured['motivo']) !== ''
                ? $structured['motivo']
                : $note->title;
            $enfermedad = isset($structured['enfermedad']) && is_string($structured['enfermedad'])
                ? $structured['enfermedad']
                : (string) ($note->subjective ?? '');

            return [
                'id' => $note->id,
                'date' => $at->toDateString(),
                'day' => $at->format('d'),
                'month' => self::MONTH_ABBR[$monthNum] ?? 'ENE',
                'year' => $at->format('Y'),
                'doctor' => $note->doctor?->user?->name ?? $note->author?->name ?? 'Médico Tratante',
                'spec' => $note->specialty?->name ?? $note->note_type->label(),
                'badge' => $note->status->label(),
                'vitals' => $this->mapVitalModel($vital),
                'motivo' => $motivo,
                'enfermedad' => $enfermedad,
                'examen' => (string) ($note->objective ?? ''),
                'diag' => $diags,
                'plan' => (string) ($note->plan ?? ''),
            ];
        })->values()->all();
    }

    /**
     * @return array<string, string>|null
     */
    public function buildLatestVitals(MedicalRecord $record): ?array
    {
        $record->loadMissing([
            'vitalSigns' => fn ($q) => $q->latest('measured_at')->limit(5),
        ]);

        $latestVital = $record->vitalSigns->first();
        if ($latestVital === null) {
            return null;
        }

        return $this->mapVitalModel($latestVital);
    }

    public function findActiveDraft(
        MedicalRecord $record,
        ?int $bookingId = null,
        ?int $episodeId = null,
        ?int $telemedicineSessionId = null,
    ): ?ClinicalNote {
        $drafts = ClinicalNote::query()
            ->where('medical_record_id', $record->id)
            ->where('note_type', ClinicalNoteType::SoapEvolution->value)
            ->where('status', ClinicalRecordStatus::Draft->value)
            ->latest('updated_at')
            ->limit(25)
            ->get();

        foreach ($drafts as $draft) {
            $structured = is_array($draft->structured_payload) ? $draft->structured_payload : [];

            if ($telemedicineSessionId !== null && (int) ($structured['telemedicine_session_id'] ?? 0) === $telemedicineSessionId) {
                return $draft;
            }

            if ($bookingId !== null && (int) $draft->appointment_booking_id === $bookingId) {
                return $draft;
            }

            if ($episodeId !== null && $bookingId === null && $telemedicineSessionId === null && (int) $draft->clinical_episode_id === $episodeId) {
                return $draft;
            }
        }

        return null;
    }

    public function findSignedNoteForTelemedicineSession(MedicalRecord $record, int $telemedicineSessionId): ?ClinicalNote
    {
        $notes = ClinicalNote::query()
            ->where('medical_record_id', $record->id)
            ->where('note_type', ClinicalNoteType::SoapEvolution->value)
            ->whereIn('status', [
                ClinicalRecordStatus::Signed->value,
                ClinicalRecordStatus::Amended->value,
            ])
            ->latest('signed_at')
            ->limit(40)
            ->get();

        foreach ($notes as $note) {
            $structured = is_array($note->structured_payload) ? $note->structured_payload : [];
            if ((int) ($structured['telemedicine_session_id'] ?? 0) === $telemedicineSessionId) {
                return $note;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function serializeDraft(ClinicalNote $draft): array
    {
        $structured = is_array($draft->structured_payload) ? $draft->structured_payload : [];
        $diagnoses = is_array($structured['diagnoses'] ?? null) ? $structured['diagnoses'] : [];

        if ($diagnoses === [] && ($draft->diagnosis_name || $draft->diagnosis_code)) {
            $diagnoses[] = [
                'id' => 'draft-dx-'.$draft->id.'-0',
                'name' => (string) ($draft->diagnosis_name ?? $draft->diagnosis_code),
                'code' => (string) ($draft->diagnosis_code ?? ''),
                'desc' => (string) ($draft->assessment ?? ''),
            ];
            foreach ($draft->secondary_diagnoses ?? [] as $idx => $sec) {
                if (is_array($sec)) {
                    $diagnoses[] = [
                        'id' => 'draft-dx-'.$draft->id.'-'.($idx + 1),
                        'name' => (string) ($sec['name'] ?? ''),
                        'code' => (string) ($sec['code'] ?? ''),
                        'desc' => (string) ($sec['desc'] ?? ''),
                    ];
                }
            }
        }

        return [
            'draftNoteId' => $draft->id,
            'updatedAt' => $draft->updated_at?->format('h:i A'),
            'vitals' => is_array($structured['vitals'] ?? null) ? $structured['vitals'] : null,
            'motivo' => (string) ($structured['motivo'] ?? ''),
            'enfermedad' => (string) ($structured['enfermedad'] ?? ($draft->subjective ?? '')),
            'examen' => (string) ($draft->objective ?? ''),
            'plan' => (string) ($draft->plan ?? ''),
            'diagnoses' => array_values($diagnoses),
            'prescriptions' => is_array($structured['prescriptions'] ?? null) ? array_values($structured['prescriptions']) : [],
            'labOrders' => is_array($structured['lab_orders'] ?? null) ? array_values($structured['lab_orders']) : [],
            'certificates' => is_array($structured['certificates'] ?? null) ? array_values($structured['certificates']) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function saveDraft(MedicalRecord $record, User $actor, array $payload): ClinicalNote
    {
        $bookingId = isset($payload['appointment_booking_id']) ? (int) $payload['appointment_booking_id'] : null;
        $episodeId = isset($payload['clinical_episode_id']) ? (int) $payload['clinical_episode_id'] : null;
        $specialtyId = isset($payload['medical_specialty_id']) ? (int) $payload['medical_specialty_id'] : null;
        $telemedicineSessionId = isset($payload['telemedicine_session_id']) ? (int) $payload['telemedicine_session_id'] : null;

        $noteAttributes = $this->buildNoteAttributes($payload);

        $existingDraft = $this->findActiveDraft($record, $bookingId, $episodeId, $telemedicineSessionId);
        if ($existingDraft !== null) {
            return $this->clinicalEventService->updateDraftClinicalNote($existingDraft, $actor, $noteAttributes);
        }

        return $this->clinicalEventService->storeClinicalNote($record, $actor, array_merge($noteAttributes, [
            'note_type' => ClinicalNoteType::SoapEvolution->value,
            'clinical_episode_id' => $episodeId,
            'appointment_booking_id' => $bookingId,
            'medical_specialty_id' => $specialtyId,
            'coding_system' => 'ICD-11',
            'visibility' => ClinicalVisibility::PatientVisible->value,
            'sign_now' => false,
        ]));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{note_code: string, signed_at: string|null, historical_consultations: list<array<string, mixed>>, already_committed: bool}
     */
    public function commitAndSign(MedicalRecord $record, User $actor, array $payload): array
    {
        $bookingId = isset($payload['appointment_booking_id']) ? (int) $payload['appointment_booking_id'] : null;
        $episodeId = isset($payload['clinical_episode_id']) ? (int) $payload['clinical_episode_id'] : null;
        $specialtyId = isset($payload['medical_specialty_id']) ? (int) $payload['medical_specialty_id'] : null;
        $telemedicineSessionId = isset($payload['telemedicine_session_id']) ? (int) $payload['telemedicine_session_id'] : null;
        $signNow = filter_var($payload['sign_now'] ?? true, FILTER_VALIDATE_BOOLEAN);

        return DB::transaction(function () use (
            $record,
            $actor,
            $payload,
            $bookingId,
            $episodeId,
            $specialtyId,
            $telemedicineSessionId,
            $signNow,
        ): array {
            if ($telemedicineSessionId !== null) {
                $existingSigned = $this->findSignedNoteForTelemedicineSession($record, $telemedicineSessionId);
                if ($existingSigned !== null) {
                    if (filter_var($payload['finalize_booking'] ?? false, FILTER_VALIDATE_BOOLEAN) && $bookingId !== null) {
                        $this->finalizeBookingIfNeeded($bookingId, $actor, 'Videoconsulta finalizada y firmada en HCE.');
                    }

                    return [
                        'note_code' => $existingSigned->note_code,
                        'signed_at' => $existingSigned->signed_at?->format('d/m/Y h:i A'),
                        'historical_consultations' => $this->buildHistoricalConsultations($record->fresh() ?? $record),
                        'already_committed' => true,
                    ];
                }
            }

            $vitals = is_array($payload['vitals'] ?? null) ? $payload['vitals'] : [];
            $this->persistVitalsIfPresent($record, $actor, $vitals, $episodeId, $bookingId, $telemedicineSessionId !== null);

            $noteAttributes = $this->buildNoteAttributes($payload);
            $existingDraft = $this->findActiveDraft($record, $bookingId, $episodeId, $telemedicineSessionId);

            if ($existingDraft !== null) {
                $note = $this->clinicalEventService->updateDraftClinicalNote($existingDraft, $actor, $noteAttributes);
                if ($signNow) {
                    $note = $this->clinicalEventService->signClinicalNote($note, $actor);
                }
            } else {
                $note = $this->clinicalEventService->storeClinicalNote($record, $actor, array_merge($noteAttributes, [
                    'note_type' => ClinicalNoteType::SoapEvolution->value,
                    'clinical_episode_id' => $episodeId,
                    'appointment_booking_id' => $bookingId,
                    'medical_specialty_id' => $specialtyId,
                    'coding_system' => 'ICD-11',
                    'visibility' => ClinicalVisibility::PatientVisible->value,
                    'sign_now' => $signNow,
                ]));
            }

            $diagnoses = is_array($payload['diagnoses'] ?? null) ? $payload['diagnoses'] : [];
            $primaryDx = $diagnoses[0] ?? null;

            $this->persistPrescriptions($record, $actor, $payload, $episodeId, $bookingId, $specialtyId, $primaryDx, $signNow);
            $this->persistDiagnosticOrders($record, $actor, $payload, $episodeId, $bookingId, $specialtyId, $signNow);

            if (filter_var($payload['finalize_booking'] ?? false, FILTER_VALIDATE_BOOLEAN) && $bookingId !== null) {
                $noteText = $telemedicineSessionId !== null
                    ? 'Videoconsulta médica finalizada y firmada en HCE.'
                    : 'Consulta médica finalizada y firmada en HCE.';
                $this->finalizeBookingIfNeeded($bookingId, $actor, $noteText);
            }

            return [
                'note_code' => $note->note_code,
                'signed_at' => $note->signed_at?->format('d/m/Y h:i A'),
                'historical_consultations' => $this->buildHistoricalConsultations($record->fresh() ?? $record),
                'already_committed' => false,
            ];
        });
    }

    /**
     * @return array{record: MedicalRecord, episode: ClinicalEpisode|null}|null
     */
    public function resolveRecordAndEpisodeForTelemedicine(TelemedicineSession $session, User $actor): ?array
    {
        $session->loadMissing('appointmentBooking');

        if ($session->appointmentBooking !== null) {
            return $this->provisionEncounter->execute($session->appointmentBooking, $actor);
        }

        if ($session->patient_user_id > 0) {
            $record = $this->ensureMedicalRecord->execute((int) $session->patient_user_id, $actor);

            return [
                'record' => $record,
                'episode' => null,
            ];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function buildNoteAttributes(array $payload): array
    {
        $diagnoses = is_array($payload['diagnoses'] ?? null) ? array_values($payload['diagnoses']) : [];
        $primaryDx = $diagnoses[0] ?? null;
        $secondaryDx = count($diagnoses) > 1 ? array_slice($diagnoses, 1) : null;

        $motivoRaw = (string) ($payload['motivo'] ?? '');
        $enfermedadRaw = (string) ($payload['enfermedad'] ?? '');
        $examenRaw = (string) ($payload['examen'] ?? '');
        $planRaw = (string) ($payload['plan'] ?? '');

        $motivoSanitized = RichTextSanitizer::sanitize($motivoRaw) ?? '';
        $enfermedadSanitized = RichTextSanitizer::sanitize($enfermedadRaw) ?? '';
        $examenSanitized = RichTextSanitizer::sanitize($examenRaw) ?? '';
        $planSanitized = RichTextSanitizer::sanitize($planRaw) ?? '';

        $motivoPlain = trim(strip_tags($motivoSanitized));
        $title = $motivoPlain !== ''
            ? mb_substr($motivoPlain, 0, 160)
            : 'Evolución de Consulta Médica';

        $subjective = trim(implode("\n\n", array_filter([
            $motivoSanitized !== '' ? $motivoSanitized : null,
            $enfermedadSanitized !== '' ? $enfermedadSanitized : null,
        ])));

        $assessment = collect($diagnoses)
            ->map(static function (mixed $d): string {
                if (! is_array($d)) {
                    return '';
                }

                $code = trim((string) ($d['code'] ?? ''));
                $name = trim((string) ($d['name'] ?? ''));
                $desc = trim((string) ($d['desc'] ?? ''));

                return trim($code.' '.$name.($desc !== '' ? ' — '.$desc : ''));
            })
            ->filter()
            ->implode('; ');

        $structuredPayload = [
            'mode' => ($payload['mode'] ?? 'in_person') === 'virtual' ? 'virtual' : 'in_person',
            'telemedicine_session_id' => isset($payload['telemedicine_session_id']) ? (int) $payload['telemedicine_session_id'] : null,
            'motivo' => $motivoSanitized,
            'enfermedad' => $enfermedadSanitized,
            'vitals' => is_array($payload['vitals'] ?? null) ? $payload['vitals'] : [],
            'diagnoses' => $diagnoses,
            'prescriptions' => is_array($payload['structured_prescriptions'] ?? null) ? array_values($payload['structured_prescriptions']) : [],
            'lab_orders' => is_array($payload['structured_lab_orders'] ?? null) ? array_values($payload['structured_lab_orders']) : [],
            'certificates' => is_array($payload['structured_certificates'] ?? null) ? array_values($payload['structured_certificates']) : [],
        ];

        return [
            'title' => $title,
            'subjective' => $subjective !== '' ? $subjective : null,
            'objective' => $examenSanitized !== '' ? $examenSanitized : null,
            'assessment' => $assessment !== '' ? $assessment : null,
            'plan' => $planSanitized !== '' ? $planSanitized : null,
            'diagnosis_code' => is_array($primaryDx) ? ($primaryDx['code'] ?? null) : null,
            'diagnosis_name' => is_array($primaryDx) ? ($primaryDx['name'] ?? null) : null,
            'secondary_diagnoses' => $secondaryDx,
            'structured_payload' => $structuredPayload,
        ];
    }

    /**
     * @param  array<string, mixed>  $vitals
     */
    private function persistVitalsIfPresent(
        MedicalRecord $record,
        User $actor,
        array $vitals,
        ?int $episodeId,
        ?int $bookingId,
        bool $isVirtual,
    ): void {
        $weight = isset($vitals['peso']) && $vitals['peso'] !== '' ? (float) $vitals['peso'] : null;
        $rawHeight = isset($vitals['talla']) && $vitals['talla'] !== '' ? (float) $vitals['talla'] : null;
        $heightCm = $rawHeight !== null ? ($rawHeight <= 3 ? round($rawHeight * 100, 1) : $rawHeight) : null;

        $hasVital = $weight !== null
            || $heightCm !== null
            || ! empty($vitals['taSis'])
            || ! empty($vitals['taDia'])
            || ! empty($vitals['fc'])
            || ! empty($vitals['fr'])
            || ! empty($vitals['temp'])
            || ! empty($vitals['spo2'])
            || ! empty($vitals['glic']);

        if (! $hasVital) {
            return;
        }

        $this->clinicalEventService->storeVitalSigns($record, $actor, [
            'clinical_episode_id' => $episodeId,
            'appointment_booking_id' => $bookingId,
            'weight_kg' => $weight,
            'height_cm' => $heightCm,
            'systolic_bp' => ! empty($vitals['taSis']) ? (int) $vitals['taSis'] : null,
            'diastolic_bp' => ! empty($vitals['taDia']) ? (int) $vitals['taDia'] : null,
            'heart_rate' => ! empty($vitals['fc']) ? (int) $vitals['fc'] : null,
            'respiratory_rate' => ! empty($vitals['fr']) ? (int) $vitals['fr'] : null,
            'temperature_c' => ! empty($vitals['temp']) ? (float) $vitals['temp'] : null,
            'spo2' => ! empty($vitals['spo2']) ? (int) $vitals['spo2'] : null,
            'glucose_mg_dl' => ! empty($vitals['glic']) ? (float) $vitals['glic'] : null,
            'notes' => $isVirtual
                ? 'Constantes registradas en videoconsulta médica.'
                : 'Constantes registradas en consulta médica.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $primaryDx
     */
    private function persistPrescriptions(
        MedicalRecord $record,
        User $actor,
        array $payload,
        ?int $episodeId,
        ?int $bookingId,
        ?int $specialtyId,
        ?array $primaryDx,
        bool $signNow,
    ): void {
        $structuredPrescriptions = is_array($payload['structured_prescriptions'] ?? null)
            ? $payload['structured_prescriptions']
            : [];

        if ($structuredPrescriptions !== []) {
            foreach ($structuredPrescriptions as $rx) {
                if (! is_array($rx) || ! is_array($rx['items'] ?? null) || $rx['items'] === []) {
                    continue;
                }

                $rxItems = [];
                foreach ($rx['items'] as $item) {
                    if (! is_array($item) || trim((string) ($item['drug'] ?? '')) === '') {
                        continue;
                    }

                    $durationRaw = trim((string) ($item['duration'] ?? ''));
                    $durationDays = preg_match('/(\d+)/', $durationRaw, $m) === 1 ? (int) $m[1] : null;
                    $presentation = trim((string) ($item['presentation'] ?? ''));
                    $dosage = trim((string) ($item['dosage'] ?? 'Según indicación'));
                    $instructions = trim((string) ($item['instructions'] ?? ''));

                    if ($presentation !== '' && ! str_contains(strtolower($instructions), strtolower($presentation))) {
                        $instructions = trim($presentation.($instructions !== '' ? ' · '.$instructions : ''));
                    }

                    $rxItems[] = [
                        'medication_name' => trim((string) $item['drug']),
                        'dosage' => $dosage !== '' ? $dosage : 'Según indicación',
                        'route' => 'Oral',
                        'frequency' => trim((string) ($item['frequency'] ?? 'Según prescripción')),
                        'duration_days' => $durationDays,
                        'instructions' => $instructions !== '' ? $instructions : null,
                    ];
                }

                if ($rxItems !== []) {
                    $this->clinicalEventService->storePrescription($record, $actor, [
                        'clinical_episode_id' => $episodeId,
                        'appointment_booking_id' => $bookingId,
                        'medical_specialty_id' => $specialtyId,
                        'diagnosis_code' => $primaryDx['code'] ?? null,
                        'diagnosis_name' => $primaryDx['name'] ?? null,
                        'general_instructions' => trim((string) ($rx['notes'] ?? '')) ?: null,
                        'items' => $rxItems,
                        'sign_now' => $signNow,
                    ]);
                }
            }

            return;
        }

        $legacyPrescriptions = is_array($payload['prescriptions'] ?? null) ? $payload['prescriptions'] : [];
        if ($legacyPrescriptions !== []) {
            $rxItems = array_map(static fn (array $p): array => [
                'medication_name' => trim((string) ($p['title'] ?? '')),
                'dosage' => 'Según indicación',
                'route' => 'Oral',
                'frequency' => trim((string) ($p['notes'] ?? 'Según prescripción')),
                'instructions' => trim((string) ($p['notes'] ?? '')),
            ], $legacyPrescriptions);

            $this->clinicalEventService->storePrescription($record, $actor, [
                'clinical_episode_id' => $episodeId,
                'appointment_booking_id' => $bookingId,
                'medical_specialty_id' => $specialtyId,
                'diagnosis_code' => $primaryDx['code'] ?? null,
                'diagnosis_name' => $primaryDx['name'] ?? null,
                'items' => $rxItems,
                'sign_now' => $signNow,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persistDiagnosticOrders(
        MedicalRecord $record,
        User $actor,
        array $payload,
        ?int $episodeId,
        ?int $bookingId,
        ?int $specialtyId,
        bool $signNow,
    ): void {
        $structuredOrders = is_array($payload['structured_lab_orders'] ?? null)
            ? $payload['structured_lab_orders']
            : [];

        if ($structuredOrders !== []) {
            foreach ($structuredOrders as $order) {
                if (! is_array($order) || ! is_array($order['studies'] ?? null)) {
                    continue;
                }

                $priorityLabel = ($order['priority'] ?? 'rutina') === 'urgente' ? 'Prioridad: Urgente. ' : '';
                $observations = trim(strip_tags((string) ($order['observations'] ?? '')));
                $interpretation = trim($priorityLabel.$observations);

                foreach ($order['studies'] as $study) {
                    $studyName = trim((string) $study);
                    if ($studyName === '') {
                        continue;
                    }

                    $lower = mb_strtolower($studyName);
                    $orderType = (str_contains($lower, 'rayos') || str_contains($lower, 'eco') || str_contains($lower, 'tomograf') || str_contains($lower, 'resonanc'))
                        ? DiagnosticOrderType::Imaging->value
                        : DiagnosticOrderType::Laboratory->value;

                    $this->clinicalEventService->storeDiagnosticReport($record, $actor, [
                        'clinical_episode_id' => $episodeId,
                        'appointment_booking_id' => $bookingId,
                        'medical_specialty_id' => $specialtyId,
                        'order_type' => $orderType,
                        'test_name' => $studyName,
                        'order_status' => DiagnosticOrderStatus::Ordered->value,
                        'clinical_interpretation' => $interpretation !== '' ? $interpretation : null,
                        'sign_now' => $signNow,
                    ]);
                }
            }

            return;
        }

        foreach ($payload['diagnostic_orders'] ?? [] as $order) {
            if (! is_array($order) || trim((string) ($order['title'] ?? '')) === '') {
                continue;
            }

            $this->clinicalEventService->storeDiagnosticReport($record, $actor, [
                'clinical_episode_id' => $episodeId,
                'appointment_booking_id' => $bookingId,
                'medical_specialty_id' => $specialtyId,
                'order_type' => DiagnosticOrderType::Laboratory->value,
                'test_name' => trim((string) $order['title']),
                'order_status' => DiagnosticOrderStatus::Ordered->value,
                'clinical_interpretation' => $order['notes'] ?? null,
                'sign_now' => $signNow,
            ]);
        }
    }

    private function finalizeBookingIfNeeded(int $bookingId, User $actor, string $notes): void
    {
        $booking = AppointmentBooking::query()->find($bookingId);
        if ($booking !== null && ! $booking->statusEnum()->isTerminal()) {
            $this->lifecycleService->transitionStatus(
                booking: $booking,
                targetStatus: AppointmentBookingStatus::Completed,
                actor: $actor,
                notes: $notes,
                bypassSequenceCheck: true,
            );
        }
    }

    /**
     * @return array<string, string>
     */
    private function mapVitalModel(?VitalSign $vital): array
    {
        return [
            'peso' => $vital?->weight_kg !== null ? (string) $vital->weight_kg : '',
            'talla' => $vital?->height_cm !== null ? (string) round($vital->height_cm / 100, 2) : '',
            'temp' => $vital?->temperature_c !== null ? (string) $vital->temperature_c : '',
            'spo2' => $vital?->spo2 !== null ? (string) $vital->spo2 : '',
            'fc' => $vital?->heart_rate !== null ? (string) $vital->heart_rate : '',
            'fr' => $vital?->respiratory_rate !== null ? (string) $vital->respiratory_rate : '',
            'glic' => $vital?->glucose_mg_dl !== null ? (string) $vital->glucose_mg_dl : '',
            'taSis' => $vital?->systolic_bp !== null ? (string) $vital->systolic_bp : '',
            'taDia' => $vital?->diastolic_bp !== null ? (string) $vital->diastolic_bp : '',
        ];
    }
}
