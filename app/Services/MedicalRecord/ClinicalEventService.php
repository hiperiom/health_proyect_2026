<?php

declare(strict_types=1);

namespace App\Services\MedicalRecord;

use App\Contracts\ClinicalAuditServiceInterface;
use App\Contracts\ClinicalEventServiceInterface;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\DiagnosticOrderStatus;
use App\Enums\DiagnosticOrderType;
use App\Enums\DiagnosticValidationStatus;
use App\Enums\MedicalHistoryCategory;
use App\Exceptions\ImmutableClinicalRecordException;
use App\Models\ClinicalNote;
use App\Models\ClinicalProcedure;
use App\Models\Concerns\ClinicallyImmutable;
use App\Models\DiagnosticReport;
use App\Models\Doctor;
use App\Models\HospitalAdmission;
use App\Models\MedicalHistory;
use App\Models\MedicalRecord;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\PatientDocument;
use App\Models\Prescription;
use App\Models\User;
use App\Models\VitalSign;
use App\Support\RichTextSanitizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClinicalEventService implements ClinicalEventServiceInterface
{
    public function __construct(
        protected ClinicalAuditServiceInterface $auditService,
    ) {}

    /** @param array<string, mixed> $payload */
    public function storeClinicalNote(MedicalRecord $record, User $actor, array $payload): ClinicalNote
    {
        return DB::transaction(function () use ($record, $actor, $payload): ClinicalNote {
            $roleSlug = $this->resolveRoleSlug($actor);
            $noteType = ClinicalNoteType::from((string) $payload['note_type']);
            $shouldSign = filter_var($payload['sign_now'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $visibility = ClinicalVisibility::tryFrom((string) ($payload['visibility'] ?? ClinicalVisibility::PatientVisible->value))
                ?? ClinicalVisibility::PatientVisible;
            $occurredAt = ! empty($payload['occurred_at']) ? $payload['occurred_at'] : now();
            $code = $this->generateUniqueCode('clinical_notes', 'note_code', 'NOT');
            $doctorId = $payload['doctor_id'] ?? $this->resolveDoctorIdForUser($actor);

            $signedAt = $shouldSign ? now() : null;
            $status = $shouldSign ? ClinicalRecordStatus::Signed : ClinicalRecordStatus::Draft;

            $note = ClinicalNote::query()->create([
                'note_code' => $code,
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
                'appointment_booking_id' => $payload['appointment_booking_id'] ?? null,
                'note_type' => $noteType,
                'title' => trim((string) $payload['title']),
                'medical_specialty_id' => $payload['medical_specialty_id'] ?? null,
                'doctor_id' => $doctorId,
                'ambulatory_id' => $payload['ambulatory_id'] ?? $actor->active_ambulatory_id,
                'subjective' => $this->nullableRichText($payload['subjective'] ?? null),
                'objective' => $this->nullableRichText($payload['objective'] ?? null),
                'assessment' => $this->nullableRichText($payload['assessment'] ?? null),
                'plan' => $this->nullableRichText($payload['plan'] ?? null),
                'coding_system' => in_array($payload['coding_system'] ?? null, ['ICD-10', 'ICD-11'], true)
                    ? (string) $payload['coding_system']
                    : 'ICD-11',
                'diagnosis_code' => $this->nullableTrim($payload['diagnosis_code'] ?? null),
                'diagnosis_name' => $this->nullableTrim($payload['diagnosis_name'] ?? null),
                'secondary_diagnoses' => is_array($payload['secondary_diagnoses'] ?? null) ? $payload['secondary_diagnoses'] : null,
                'structured_payload' => is_array($payload['structured_payload'] ?? null) ? $payload['structured_payload'] : null,
                'status' => $status,
                'visibility' => $visibility,
                'author_user_id' => $actor->id,
                'author_role_slug' => $roleSlug,
                'signed_at' => $signedAt,
                'signed_by_user_id' => $shouldSign ? $actor->id : null,
                'signature_hash' => $shouldSign ? $this->buildNoteHash($code, $record->id, $actor->id, $signedAt?->toIso8601String() ?? '', $payload) : null,
                'occurred_at' => $occurredAt,
            ]);

            $this->auditService->record(
                action: $shouldSign ? 'signed' : 'created',
                record: $record,
                encounterId: $note->clinical_episode_id,
                auditable: $note,
                actor: $actor,
                context: [
                    'note_code' => $note->note_code,
                    'note_type' => $noteType->value,
                    'visibility' => $visibility->value,
                    'status' => $status->value,
                ],
            );

            return $note;
        });
    }

    /** @param array<string, mixed> $payload */
    public function updateDraftClinicalNote(ClinicalNote $note, User $actor, array $payload): ClinicalNote
    {
        if ($note->signed_at !== null || $note->status !== ClinicalRecordStatus::Draft) {
            throw new ImmutableClinicalRecordException;
        }

        $note->fill([
            'title' => array_key_exists('title', $payload) ? trim((string) $payload['title']) : $note->title,
            'subjective' => array_key_exists('subjective', $payload) ? $this->nullableRichText($payload['subjective']) : $note->subjective,
            'objective' => array_key_exists('objective', $payload) ? $this->nullableRichText($payload['objective']) : $note->objective,
            'assessment' => array_key_exists('assessment', $payload) ? $this->nullableRichText($payload['assessment']) : $note->assessment,
            'plan' => array_key_exists('plan', $payload) ? $this->nullableRichText($payload['plan']) : $note->plan,
            'coding_system' => array_key_exists('coding_system', $payload) ? (string) $payload['coding_system'] : $note->coding_system,
            'diagnosis_code' => array_key_exists('diagnosis_code', $payload) ? $this->nullableTrim($payload['diagnosis_code']) : $note->diagnosis_code,
            'diagnosis_name' => array_key_exists('diagnosis_name', $payload) ? $this->nullableTrim($payload['diagnosis_name']) : $note->diagnosis_name,
            'secondary_diagnoses' => array_key_exists('secondary_diagnoses', $payload)
                ? (is_array($payload['secondary_diagnoses']) ? $payload['secondary_diagnoses'] : null)
                : $note->secondary_diagnoses,
            'structured_payload' => array_key_exists('structured_payload', $payload)
                ? (is_array($payload['structured_payload']) ? $payload['structured_payload'] : null)
                : $note->structured_payload,
            'visibility' => array_key_exists('visibility', $payload)
                ? (ClinicalVisibility::tryFrom((string) $payload['visibility']) ?? $note->visibility)
                : $note->visibility,
        ]);
        $note->save();

        $this->auditService->record(
            action: 'updated_draft',
            record: $note->medicalRecord,
            encounterId: $note->clinical_episode_id,
            auditable: $note,
            actor: $actor,
            context: ['note_code' => $note->note_code],
        );

        return $note;
    }

    public function signClinicalNote(ClinicalNote $note, User $actor): ClinicalNote
    {
        if ($note->signed_at !== null) {
            throw new ImmutableClinicalRecordException('Esta nota clínica ya se encuentra firmada.');
        }

        $signedAt = now();
        $note->status = ClinicalRecordStatus::Signed;
        $note->signed_at = $signedAt;
        $note->signed_by_user_id = $actor->id;
        $note->signature_hash = $this->buildNoteHash(
            $note->note_code,
            $note->medical_record_id,
            $actor->id,
            $signedAt->toIso8601String(),
            [
                'title' => $note->title,
                'subjective' => $note->subjective,
                'objective' => $note->objective,
                'assessment' => $note->assessment,
                'plan' => $note->plan,
                'diagnosis_code' => $note->diagnosis_code,
            ],
        );
        $note->save();

        $this->auditService->record(
            action: 'signed',
            record: $note->medicalRecord,
            encounterId: $note->clinical_episode_id,
            auditable: $note,
            actor: $actor,
            context: ['note_code' => $note->note_code],
        );

        return $note;
    }

    /** @param array<string, mixed> $payload */
    public function storeVitalSigns(MedicalRecord $record, User $actor, array $payload): VitalSign
    {
        return DB::transaction(function () use ($record, $actor, $payload): VitalSign {
            $weight = isset($payload['weight_kg']) && $payload['weight_kg'] !== '' ? (float) $payload['weight_kg'] : null;
            $height = isset($payload['height_cm']) && $payload['height_cm'] !== '' ? (float) $payload['height_cm'] : null;
            $bmi = null;

            if ($weight !== null && $height !== null && $height > 0) {
                $heightMeters = $height / 100;
                $bmi = round($weight / ($heightMeters * $heightMeters), 2);
            }

            $code = $this->generateUniqueCode('vital_signs', 'record_code', 'VIT');
            $signedAt = now();
            $measuredAt = ! empty($payload['measured_at']) ? $payload['measured_at'] : $signedAt;
            $roleSlug = $this->resolveRoleSlug($actor);

            $vitals = VitalSign::query()->create([
                'record_code' => $code,
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
                'appointment_booking_id' => $payload['appointment_booking_id'] ?? null,
                'weight_kg' => $weight,
                'height_cm' => $height,
                'bmi' => $bmi,
                'systolic_bp' => isset($payload['systolic_bp']) && $payload['systolic_bp'] !== '' ? (int) $payload['systolic_bp'] : null,
                'diastolic_bp' => isset($payload['diastolic_bp']) && $payload['diastolic_bp'] !== '' ? (int) $payload['diastolic_bp'] : null,
                'heart_rate' => isset($payload['heart_rate']) && $payload['heart_rate'] !== '' ? (int) $payload['heart_rate'] : null,
                'respiratory_rate' => isset($payload['respiratory_rate']) && $payload['respiratory_rate'] !== '' ? (int) $payload['respiratory_rate'] : null,
                'temperature_c' => isset($payload['temperature_c']) && $payload['temperature_c'] !== '' ? (float) $payload['temperature_c'] : null,
                'spo2' => isset($payload['spo2']) && $payload['spo2'] !== '' ? (int) $payload['spo2'] : null,
                'glucose_mg_dl' => isset($payload['glucose_mg_dl']) && $payload['glucose_mg_dl'] !== '' ? (float) $payload['glucose_mg_dl'] : null,
                'pain_scale' => isset($payload['pain_scale']) && $payload['pain_scale'] !== '' ? (int) $payload['pain_scale'] : null,
                'triage_level' => $this->nullableTrim($payload['triage_level'] ?? null),
                'notes' => $this->nullableTrim($payload['notes'] ?? null),
                'status' => ClinicalRecordStatus::Signed,
                'visibility' => ClinicalVisibility::PatientVisible,
                'author_user_id' => $actor->id,
                'author_role_slug' => $roleSlug,
                'signed_at' => $signedAt,
                'signed_by_user_id' => $actor->id,
                'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                    'code' => $code,
                    'record_id' => $record->id,
                    'weight_kg' => $weight,
                    'height_cm' => $height,
                    'bmi' => $bmi,
                    'systolic_bp' => $payload['systolic_bp'] ?? null,
                    'diastolic_bp' => $payload['diastolic_bp'] ?? null,
                    'heart_rate' => $payload['heart_rate'] ?? null,
                    'spo2' => $payload['spo2'] ?? null,
                    'signed_at' => $signedAt->toIso8601String(),
                ]),
                'measured_at' => $measuredAt,
            ]);

            $this->auditService->record(
                action: 'signed',
                record: $record,
                encounterId: $vitals->clinical_episode_id,
                auditable: $vitals,
                actor: $actor,
                context: ['record_code' => $vitals->record_code, 'triage_level' => $vitals->triage_level],
            );

            return $vitals;
        });
    }

    /** @param array<string, mixed> $payload */
    public function storePrescription(MedicalRecord $record, User $actor, array $payload): Prescription
    {
        return DB::transaction(function () use ($record, $actor, $payload): Prescription {
            $shouldSign = filter_var($payload['sign_now'] ?? true, FILTER_VALIDATE_BOOLEAN);
            $code = $this->generateUniqueCode('prescriptions', 'prescription_code', 'REC');
            $signedAt = $shouldSign ? now() : null;
            $roleSlug = $this->resolveRoleSlug($actor);
            $doctorId = $payload['doctor_id'] ?? $this->resolveDoctorIdForUser($actor);

            $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
            if ($items === []) {
                throw ValidationException::withMessages([
                    'items' => 'Debes indicar al menos un medicamento en el récipe.',
                ]);
            }

            $prescription = Prescription::query()->create([
                'prescription_code' => $code,
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
                'appointment_booking_id' => $payload['appointment_booking_id'] ?? null,
                'doctor_id' => $doctorId,
                'medical_specialty_id' => $payload['medical_specialty_id'] ?? null,
                'coding_system' => $payload['coding_system'] ?? 'ICD-11',
                'diagnosis_code' => $this->nullableTrim($payload['diagnosis_code'] ?? null),
                'diagnosis_name' => $this->nullableTrim($payload['diagnosis_name'] ?? null),
                'general_instructions' => $this->nullableTrim($payload['general_instructions'] ?? null),
                'valid_until' => ! empty($payload['valid_until']) ? $payload['valid_until'] : now()->addDays(30)->toDateString(),
                'status' => $shouldSign ? ClinicalRecordStatus::Signed : ClinicalRecordStatus::Draft,
                'visibility' => ClinicalVisibility::PatientVisible,
                'author_user_id' => $actor->id,
                'author_role_slug' => $roleSlug,
                'signed_at' => $signedAt,
                'signed_by_user_id' => $shouldSign ? $actor->id : null,
                'signature_hash' => $shouldSign ? ClinicallyImmutable::computeSignatureHash([
                    'code' => $code,
                    'record_id' => $record->id,
                    'doctor_id' => $doctorId,
                    'items' => $items,
                    'signed_at' => $signedAt?->toIso8601String(),
                ]) : null,
                'issued_at' => now(),
            ]);

            foreach ($items as $item) {
                $prescription->items()->create([
                    'medication_name' => trim((string) ($item['medication_name'] ?? '')),
                    'active_ingredient' => $this->nullableTrim($item['active_ingredient'] ?? null),
                    'dosage' => trim((string) ($item['dosage'] ?? '')),
                    'route' => $this->nullableTrim($item['route'] ?? 'Oral'),
                    'frequency' => trim((string) ($item['frequency'] ?? '')),
                    'duration_days' => isset($item['duration_days']) && $item['duration_days'] !== '' ? (int) $item['duration_days'] : null,
                    'quantity' => $this->nullableTrim($item['quantity'] ?? null),
                    'instructions' => $this->nullableTrim($item['instructions'] ?? null),
                    'is_chronic' => filter_var($item['is_chronic'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ]);
            }

            $this->auditService->record(
                action: $shouldSign ? 'signed' : 'created',
                record: $record,
                encounterId: $prescription->clinical_episode_id,
                auditable: $prescription,
                actor: $actor,
                context: ['prescription_code' => $prescription->prescription_code, 'items_count' => count($items)],
            );

            return $prescription->load('items');
        });
    }

    public function signPrescription(Prescription $prescription, User $actor): Prescription
    {
        if ($prescription->signed_at !== null) {
            throw new ImmutableClinicalRecordException('Este récipe ya se encuentra firmado.');
        }

        $prescription->loadMissing('items');
        $signedAt = now();
        $prescription->status = ClinicalRecordStatus::Signed;
        $prescription->signed_at = $signedAt;
        $prescription->signed_by_user_id = $actor->id;
        $prescription->signature_hash = ClinicallyImmutable::computeSignatureHash([
            'code' => $prescription->prescription_code,
            'record_id' => $prescription->medical_record_id,
            'doctor_id' => $prescription->doctor_id,
            'items' => $prescription->items->map(static fn ($i) => [
                'medication_name' => $i->medication_name,
                'dosage' => $i->dosage,
                'frequency' => $i->frequency,
                'duration_days' => $i->duration_days,
            ])->all(),
            'signed_at' => $signedAt->toIso8601String(),
        ]);
        $prescription->save();

        $this->auditService->record(
            action: 'signed',
            record: $prescription->medicalRecord,
            encounterId: $prescription->clinical_episode_id,
            auditable: $prescription,
            actor: $actor,
            context: ['prescription_code' => $prescription->prescription_code],
        );

        return $prescription;
    }

    /** @param array<string, mixed> $payload */
    public function storeDiagnosticReport(
        MedicalRecord $record,
        User $actor,
        array $payload,
        ?UploadedFile $attachment = null,
    ): DiagnosticReport {
        return DB::transaction(function () use ($record, $actor, $payload, $attachment): DiagnosticReport {
            $orderType = DiagnosticOrderType::from((string) ($payload['order_type'] ?? DiagnosticOrderType::Laboratory->value));
            $orderStatus = DiagnosticOrderStatus::from((string) ($payload['order_status'] ?? DiagnosticOrderStatus::Ordered->value));
            $abnormalFlag = $this->nullableTrim($payload['abnormal_flag'] ?? null);
            $hasResult = ! empty($payload['result_summary']) || $attachment !== null;
            if ($hasResult && $orderStatus === DiagnosticOrderStatus::Ordered) {
                $orderStatus = DiagnosticOrderStatus::Final;
            }

            $shouldSign = filter_var($payload['sign_now'] ?? ($orderStatus === DiagnosticOrderStatus::Final), FILTER_VALIDATE_BOOLEAN);
            $releaseNow = $shouldSign
                && $orderStatus === DiagnosticOrderStatus::Final
                && $abnormalFlag !== 'critical'
                && filter_var($payload['release_to_patient'] ?? true, FILTER_VALIDATE_BOOLEAN);

            $patientDocument = $attachment !== null
                ? $this->storePatientDocumentAttachment($record->patient_user_id, $actor, $attachment, (string) $payload['test_name'])
                : null;

            $code = $this->generateUniqueCode('diagnostic_reports', 'order_code', 'EST');
            $signedAt = $shouldSign ? now() : null;
            $roleSlug = $this->resolveRoleSlug($actor);
            $doctorId = $payload['ordered_by_doctor_id'] ?? $this->resolveDoctorIdForUser($actor);

            $report = DiagnosticReport::query()->create([
                'order_code' => $code,
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
                'appointment_booking_id' => $payload['appointment_booking_id'] ?? null,
                'medical_specialty_id' => $payload['medical_specialty_id'] ?? null,
                'ordered_by_doctor_id' => $doctorId,
                'order_type' => $orderType,
                'test_name' => trim((string) $payload['test_name']),
                'loinc_code' => $this->nullableTrim($payload['loinc_code'] ?? null),
                'order_status' => $orderStatus,
                'result_summary' => $this->nullableRichText($payload['result_summary'] ?? null),
                'reference_range' => $this->nullableTrim($payload['reference_range'] ?? null),
                'abnormal_flag' => $abnormalFlag,
                'clinical_interpretation' => $this->nullableRichText($payload['clinical_interpretation'] ?? null),
                'source' => 'institutional',
                'validation_status' => DiagnosticValidationStatus::NotRequired,
                'released_to_patient_at' => $releaseNow ? now() : null,
                'patient_document_id' => $patientDocument?->id,
                'status' => $shouldSign ? ClinicalRecordStatus::Signed : ClinicalRecordStatus::Draft,
                'visibility' => ClinicalVisibility::PatientVisible,
                'author_user_id' => $actor->id,
                'author_role_slug' => $roleSlug,
                'signed_at' => $signedAt,
                'signed_by_user_id' => $shouldSign ? $actor->id : null,
                'signature_hash' => $shouldSign ? ClinicallyImmutable::computeSignatureHash([
                    'code' => $code,
                    'record_id' => $record->id,
                    'test_name' => trim((string) $payload['test_name']),
                    'order_status' => $orderStatus->value,
                    'abnormal_flag' => $abnormalFlag,
                    'signed_at' => $signedAt?->toIso8601String(),
                ]) : null,
                'occurred_at' => ! empty($payload['occurred_at']) ? $payload['occurred_at'] : now(),
            ]);

            $this->auditService->record(
                action: $shouldSign ? 'signed' : 'created',
                record: $record,
                encounterId: $report->clinical_episode_id,
                auditable: $report,
                actor: $actor,
                context: [
                    'order_code' => $report->order_code,
                    'order_type' => $orderType->value,
                    'order_status' => $orderStatus->value,
                    'abnormal_flag' => $abnormalFlag,
                    'released' => $releaseNow,
                ],
            );

            return $report;
        });
    }

    /** @param array<string, mixed> $payload */
    public function updateDiagnosticReport(
        DiagnosticReport $report,
        User $actor,
        array $payload,
        ?UploadedFile $attachment = null,
    ): DiagnosticReport {
        $roleSlug = $this->resolveRoleSlug($actor);

        if ($roleSlug === 'enfermeria') {
            if (($payload['order_status'] ?? null) !== DiagnosticOrderStatus::SampleCollected->value) {
                throw ValidationException::withMessages([
                    'order_status' => 'Enfermería solo puede actualizar una orden diagnóstica a estado "Muestra Tomada".',
                ]);
            }

            $report->allowSystemTransition();
            $report->order_status = DiagnosticOrderStatus::SampleCollected;
            $report->save();

            $this->auditService->record(
                action: 'sample_collected',
                record: $report->medicalRecord,
                encounterId: $report->clinical_episode_id,
                auditable: $report,
                actor: $actor,
                context: ['order_code' => $report->order_code],
            );

            return $report;
        }

        if ($report->signed_at !== null) {
            throw new ImmutableClinicalRecordException;
        }

        $patientDocument = $attachment !== null
            ? $this->storePatientDocumentAttachment($report->medicalRecord->patient_user_id, $actor, $attachment, $report->test_name)
            : null;

        $orderStatus = isset($payload['order_status'])
            ? DiagnosticOrderStatus::from((string) $payload['order_status'])
            : $report->order_status;
        $abnormalFlag = array_key_exists('abnormal_flag', $payload)
            ? $this->nullableTrim($payload['abnormal_flag'])
            : $report->abnormal_flag;

        $report->fill([
            'order_status' => $orderStatus,
            'result_summary' => array_key_exists('result_summary', $payload) ? $this->nullableRichText($payload['result_summary']) : $report->result_summary,
            'reference_range' => array_key_exists('reference_range', $payload) ? $this->nullableTrim($payload['reference_range']) : $report->reference_range,
            'abnormal_flag' => $abnormalFlag,
            'clinical_interpretation' => array_key_exists('clinical_interpretation', $payload) ? $this->nullableRichText($payload['clinical_interpretation']) : $report->clinical_interpretation,
            'patient_document_id' => $patientDocument?->id ?? $report->patient_document_id,
        ]);

        if (filter_var($payload['sign_now'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $signedAt = now();
            $report->status = ClinicalRecordStatus::Signed;
            $report->signed_at = $signedAt;
            $report->signed_by_user_id = $actor->id;
            $report->signature_hash = ClinicallyImmutable::computeSignatureHash([
                'code' => $report->order_code,
                'record_id' => $report->medical_record_id,
                'test_name' => $report->test_name,
                'order_status' => $orderStatus->value,
                'abnormal_flag' => $abnormalFlag,
                'signed_at' => $signedAt->toIso8601String(),
            ]);

            if ($orderStatus === DiagnosticOrderStatus::Final && $abnormalFlag !== 'critical') {
                $report->released_to_patient_at = now();
            }
        }

        $report->save();

        $this->auditService->record(
            action: $report->signed_at !== null ? 'signed' : 'updated_draft',
            record: $report->medicalRecord,
            encounterId: $report->clinical_episode_id,
            auditable: $report,
            actor: $actor,
            context: ['order_code' => $report->order_code, 'order_status' => $orderStatus->value],
        );

        return $report;
    }

    /** @param array<string, mixed> $payload */
    public function storePatientContributedStudy(
        MedicalRecord $record,
        User $actor,
        array $payload,
        UploadedFile $file,
    ): DiagnosticReport {
        return DB::transaction(function () use ($record, $actor, $payload, $file): DiagnosticReport {
            $testName = trim((string) $payload['test_name']);
            $document = $this->storePatientDocumentAttachment($record->patient_user_id, $actor, $file, $testName);
            $code = $this->generateUniqueCode('diagnostic_reports', 'order_code', 'EST-PAC');
            $signedAt = now();

            $report = DiagnosticReport::query()->create([
                'order_code' => $code,
                'medical_record_id' => $record->id,
                'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
                'order_type' => DiagnosticOrderType::tryFrom((string) ($payload['order_type'] ?? DiagnosticOrderType::Laboratory->value))
                    ?? DiagnosticOrderType::Laboratory,
                'test_name' => $testName,
                'order_status' => DiagnosticOrderStatus::Final,
                'result_summary' => $this->nullableTrim($payload['notes'] ?? null),
                'source' => 'patient_contributed',
                'validation_status' => DiagnosticValidationStatus::PendingValidation,
                'released_to_patient_at' => $signedAt,
                'patient_document_id' => $document->id,
                'status' => ClinicalRecordStatus::Signed,
                'visibility' => ClinicalVisibility::PatientVisible,
                'author_user_id' => $actor->id,
                'author_role_slug' => 'paciente',
                'signed_at' => $signedAt,
                'signed_by_user_id' => $actor->id,
                'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                    'code' => $code,
                    'record_id' => $record->id,
                    'source' => 'patient_contributed',
                    'document_id' => $document->id,
                    'signed_at' => $signedAt->toIso8601String(),
                ]),
                'occurred_at' => ! empty($payload['study_date']) ? $payload['study_date'] : $signedAt,
            ]);

            $this->auditService->record(
                action: 'patient_uploaded',
                record: $record,
                auditable: $report,
                actor: $actor,
                context: ['order_code' => $report->order_code, 'document_id' => $document->id],
            );

            return $report;
        });
    }

    public function validatePatientStudy(
        DiagnosticReport $report,
        User $actor,
        string $decision,
        ?string $notes = null,
    ): DiagnosticReport {
        if ($report->source !== 'patient_contributed') {
            throw ValidationException::withMessages([
                'validation' => 'Solo los estudios aportados por el paciente requieren validación médica.',
            ]);
        }

        $status = $decision === 'validated'
            ? DiagnosticValidationStatus::Validated
            : DiagnosticValidationStatus::Rejected;

        $report->allowSystemTransition();
        $report->validation_status = $status;
        $report->validated_by_user_id = $actor->id;
        $report->validated_at = now();
        $report->validation_notes = $this->nullableTrim($notes);
        $report->save();

        $this->auditService->record(
            action: 'validated_study',
            record: $report->medicalRecord,
            encounterId: $report->clinical_episode_id,
            auditable: $report,
            actor: $actor,
            context: ['order_code' => $report->order_code, 'decision' => $status->value],
        );

        return $report;
    }

    public function releaseDiagnosticReportToPatient(DiagnosticReport $report, User $actor): DiagnosticReport
    {
        $report->allowSystemTransition();
        $report->released_to_patient_at = now();
        $report->save();

        $this->auditService->record(
            action: 'released_study',
            record: $report->medicalRecord,
            encounterId: $report->clinical_episode_id,
            auditable: $report,
            actor: $actor,
            context: ['order_code' => $report->order_code],
        );

        return $report;
    }

    /** @param array<string, mixed> $payload */
    public function storeMedicalHistory(MedicalRecord $record, User $actor, array $payload): MedicalHistory
    {
        $code = $this->generateUniqueCode('medical_histories', 'history_code', 'HIS');
        $signedAt = now();
        $roleSlug = $this->resolveRoleSlug($actor);
        $category = MedicalHistoryCategory::from((string) $payload['category']);

        $history = MedicalHistory::query()->create([
            'history_code' => $code,
            'medical_record_id' => $record->id,
            'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
            'category' => $category,
            'title' => trim((string) $payload['title']),
            'description' => $this->nullableTrim($payload['description'] ?? null),
            'coding_system' => $this->nullableTrim($payload['coding_system'] ?? null),
            'code' => $this->nullableTrim($payload['code'] ?? null),
            'event_date' => ! empty($payload['event_date']) ? $payload['event_date'] : null,
            'relative_relationship' => $this->nullableTrim($payload['relative_relationship'] ?? null),
            'status' => ClinicalRecordStatus::Signed,
            'visibility' => ClinicalVisibility::PatientVisible,
            'author_user_id' => $actor->id,
            'author_role_slug' => $roleSlug,
            'signed_at' => $signedAt,
            'signed_by_user_id' => $actor->id,
            'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                'code' => $code,
                'record_id' => $record->id,
                'category' => $category->value,
                'title' => trim((string) $payload['title']),
                'signed_at' => $signedAt->toIso8601String(),
            ]),
            'occurred_at' => ! empty($payload['event_date']) ? $payload['event_date'] : $signedAt,
        ]);

        $this->auditService->record(
            action: 'signed',
            record: $record,
            encounterId: $history->clinical_episode_id,
            auditable: $history,
            actor: $actor,
            context: ['history_code' => $history->history_code, 'category' => $category->value],
        );

        return $history;
    }

    /** @param array<string, mixed> $payload */
    public function storeAllergy(MedicalRecord $record, User $actor, array $payload): PatientAllergy
    {
        $substance = trim((string) $payload['substance']);
        $allergy = PatientAllergy::query()->create([
            'medical_record_id' => $record->id,
            'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
            'substance' => $substance,
            'category' => (string) ($payload['category'] ?? 'medication'),
            'criticality' => (string) ($payload['criticality'] ?? 'high'),
            'reaction' => $this->nullableTrim($payload['reaction'] ?? null),
            'clinical_status' => 'active',
            'recorded_by_user_id' => $actor->id,
            'recorded_by_role' => $this->resolveRoleSlug($actor),
            'recorded_at' => now(),
        ]);

        // Keep legacy `medical_records.allergies` JSON array synchronized
        $existing = is_array($record->allergies) ? $record->allergies : [];
        if (! in_array($substance, $existing, true)) {
            $existing[] = $substance;
            $record->allergies = array_values($existing);
            $record->save();
        }

        $this->auditService->record(
            action: 'created',
            record: $record,
            encounterId: $allergy->clinical_episode_id,
            auditable: $allergy,
            actor: $actor,
            context: ['substance' => $substance, 'criticality' => $allergy->criticality],
        );

        return $allergy;
    }

    public function updateAllergyStatus(PatientAllergy $allergy, User $actor, string $status): PatientAllergy
    {
        $allergy->clinical_status = $status;
        $allergy->save();

        $this->auditService->record(
            action: 'updated_status',
            record: $allergy->medicalRecord,
            auditable: $allergy,
            actor: $actor,
            context: ['clinical_status' => $status],
        );

        return $allergy;
    }

    /** @param array<string, mixed> $payload */
    public function storeCondition(MedicalRecord $record, User $actor, array $payload): PatientCondition
    {
        $condition = PatientCondition::query()->create([
            'medical_record_id' => $record->id,
            'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
            'coding_system' => in_array($payload['coding_system'] ?? null, ['ICD-10', 'ICD-11'], true)
                ? (string) $payload['coding_system']
                : 'ICD-11',
            'code' => $this->nullableTrim($payload['code'] ?? null),
            'display_name' => trim((string) $payload['display_name']),
            'category' => (string) ($payload['category'] ?? 'chronic'),
            'severity' => $this->nullableTrim($payload['severity'] ?? null),
            'clinical_status' => 'active',
            'is_pinned_alert' => filter_var($payload['is_pinned_alert'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'onset_date' => ! empty($payload['onset_date']) ? $payload['onset_date'] : null,
            'notes' => $this->nullableTrim($payload['notes'] ?? null),
            'recorded_by_user_id' => $actor->id,
            'recorded_by_role' => $this->resolveRoleSlug($actor),
        ]);

        $this->auditService->record(
            action: 'created',
            record: $record,
            encounterId: $condition->clinical_episode_id,
            auditable: $condition,
            actor: $actor,
            context: ['category' => $condition->category, 'is_pinned_alert' => $condition->is_pinned_alert],
        );

        return $condition;
    }

    public function updateConditionStatus(PatientCondition $condition, User $actor, string $status): PatientCondition
    {
        $condition->clinical_status = $status;
        $condition->save();

        $this->auditService->record(
            action: 'updated_status',
            record: $condition->medicalRecord,
            auditable: $condition,
            actor: $actor,
            context: ['clinical_status' => $status],
        );

        return $condition;
    }

    /** @param array<string, mixed> $payload */
    public function storeHospitalAdmission(MedicalRecord $record, User $actor, array $payload): HospitalAdmission
    {
        $shouldSign = filter_var($payload['sign_now'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $code = $this->generateUniqueCode('hospital_admissions', 'admission_code', 'HOS');
        $signedAt = $shouldSign ? now() : null;
        $doctorId = $payload['attending_doctor_id'] ?? $this->resolveDoctorIdForUser($actor);

        $admission = HospitalAdmission::query()->create([
            'admission_code' => $code,
            'medical_record_id' => $record->id,
            'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
            'ambulatory_id' => $payload['ambulatory_id'] ?? $actor->active_ambulatory_id,
            'attending_doctor_id' => $doctorId,
            'medical_specialty_id' => $payload['medical_specialty_id'] ?? null,
            'ward_or_room' => $this->nullableTrim($payload['ward_or_room'] ?? null),
            'admission_type' => (string) ($payload['admission_type'] ?? 'inpatient'),
            'admission_diagnosis_code' => $this->nullableTrim($payload['admission_diagnosis_code'] ?? null),
            'admission_diagnosis_name' => trim((string) $payload['admission_diagnosis_name']),
            'discharge_diagnosis_code' => $this->nullableTrim($payload['discharge_diagnosis_code'] ?? null),
            'discharge_diagnosis_name' => $this->nullableTrim($payload['discharge_diagnosis_name'] ?? null),
            'coding_system' => in_array($payload['coding_system'] ?? null, ['ICD-10', 'ICD-11'], true)
                ? (string) $payload['coding_system']
                : 'ICD-11',
            'epicrisis' => $this->nullableRichText($payload['epicrisis'] ?? null),
            'discharge_instructions' => $this->nullableRichText($payload['discharge_instructions'] ?? null),
            'admitted_at' => ! empty($payload['admitted_at']) ? $payload['admitted_at'] : now(),
            'discharged_at' => ! empty($payload['discharged_at']) ? $payload['discharged_at'] : null,
            'status' => $shouldSign ? ClinicalRecordStatus::Signed : ClinicalRecordStatus::Draft,
            'visibility' => ClinicalVisibility::PatientVisible,
            'author_user_id' => $actor->id,
            'author_role_slug' => $this->resolveRoleSlug($actor),
            'signed_at' => $signedAt,
            'signed_by_user_id' => $shouldSign ? $actor->id : null,
            'signature_hash' => $shouldSign ? ClinicallyImmutable::computeSignatureHash([
                'code' => $code,
                'record_id' => $record->id,
                'admission_diagnosis_name' => trim((string) $payload['admission_diagnosis_name']),
                'signed_at' => $signedAt?->toIso8601String(),
            ]) : null,
        ]);

        $this->auditService->record(
            action: $shouldSign ? 'signed' : 'created',
            record: $record,
            encounterId: $admission->clinical_episode_id,
            auditable: $admission,
            actor: $actor,
            context: ['admission_code' => $admission->admission_code],
        );

        return $admission;
    }

    public function signHospitalAdmission(HospitalAdmission $admission, User $actor): HospitalAdmission
    {
        if ($admission->signed_at !== null) {
            throw new ImmutableClinicalRecordException('Este ingreso hospitalario ya está firmado.');
        }

        $signedAt = now();
        $admission->status = ClinicalRecordStatus::Signed;
        $admission->signed_at = $signedAt;
        $admission->signed_by_user_id = $actor->id;
        $admission->signature_hash = ClinicallyImmutable::computeSignatureHash([
            'code' => $admission->admission_code,
            'record_id' => $admission->medical_record_id,
            'admission_diagnosis_name' => $admission->admission_diagnosis_name,
            'signed_at' => $signedAt->toIso8601String(),
        ]);
        $admission->save();

        $this->auditService->record(
            action: 'signed',
            record: $admission->medicalRecord,
            encounterId: $admission->clinical_episode_id,
            auditable: $admission,
            actor: $actor,
            context: ['admission_code' => $admission->admission_code],
        );

        return $admission;
    }

    /** @param array<string, mixed> $payload */
    public function storeClinicalProcedure(MedicalRecord $record, User $actor, array $payload): ClinicalProcedure
    {
        $shouldSign = filter_var($payload['sign_now'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $code = $this->generateUniqueCode('clinical_procedures', 'procedure_code', 'CIR');
        $signedAt = $shouldSign ? now() : null;
        $doctorId = $payload['surgeon_doctor_id'] ?? $this->resolveDoctorIdForUser($actor);

        $procedure = ClinicalProcedure::query()->create([
            'procedure_code' => $code,
            'medical_record_id' => $record->id,
            'clinical_episode_id' => $payload['clinical_episode_id'] ?? null,
            'hospital_admission_id' => $payload['hospital_admission_id'] ?? null,
            'medical_specialty_id' => $payload['medical_specialty_id'] ?? null,
            'surgeon_doctor_id' => $doctorId,
            'procedure_name' => trim((string) $payload['procedure_name']),
            'procedure_code_std' => $this->nullableTrim($payload['procedure_code_std'] ?? null),
            'anesthesia_type' => $this->nullableTrim($payload['anesthesia_type'] ?? null),
            'operative_note' => $this->nullableRichText($payload['operative_note'] ?? null),
            'findings' => $this->nullableRichText($payload['findings'] ?? null),
            'complications' => $this->nullableTrim($payload['complications'] ?? null),
            'post_op_instructions' => $this->nullableRichText($payload['post_op_instructions'] ?? null),
            'performed_at' => ! empty($payload['performed_at']) ? $payload['performed_at'] : now(),
            'status' => $shouldSign ? ClinicalRecordStatus::Signed : ClinicalRecordStatus::Draft,
            'visibility' => ClinicalVisibility::PatientVisible,
            'author_user_id' => $actor->id,
            'author_role_slug' => $this->resolveRoleSlug($actor),
            'signed_at' => $signedAt,
            'signed_by_user_id' => $shouldSign ? $actor->id : null,
            'signature_hash' => $shouldSign ? ClinicallyImmutable::computeSignatureHash([
                'code' => $code,
                'record_id' => $record->id,
                'procedure_name' => trim((string) $payload['procedure_name']),
                'signed_at' => $signedAt?->toIso8601String(),
            ]) : null,
        ]);

        $this->auditService->record(
            action: $shouldSign ? 'signed' : 'created',
            record: $record,
            encounterId: $procedure->clinical_episode_id,
            auditable: $procedure,
            actor: $actor,
            context: ['procedure_code' => $procedure->procedure_code],
        );

        return $procedure;
    }

    public function signClinicalProcedure(ClinicalProcedure $procedure, User $actor): ClinicalProcedure
    {
        if ($procedure->signed_at !== null) {
            throw new ImmutableClinicalRecordException('Este procedimiento/cirugía ya está firmado.');
        }

        $signedAt = now();
        $procedure->status = ClinicalRecordStatus::Signed;
        $procedure->signed_at = $signedAt;
        $procedure->signed_by_user_id = $actor->id;
        $procedure->signature_hash = ClinicallyImmutable::computeSignatureHash([
            'code' => $procedure->procedure_code,
            'record_id' => $procedure->medical_record_id,
            'procedure_name' => $procedure->procedure_name,
            'signed_at' => $signedAt->toIso8601String(),
        ]);
        $procedure->save();

        $this->auditService->record(
            action: 'signed',
            record: $procedure->medicalRecord,
            encounterId: $procedure->clinical_episode_id,
            auditable: $procedure,
            actor: $actor,
            context: ['procedure_code' => $procedure->procedure_code],
        );

        return $procedure;
    }

    private function storePatientDocumentAttachment(int $patientUserId, User $actor, UploadedFile $file, string $description): PatientDocument
    {
        $path = Storage::disk('local')->putFile('patient-documents/'.$patientUserId, $file);

        return PatientDocument::query()->create([
            'patient_user_id' => $patientUserId,
            'uploaded_by_user_id' => $actor->id,
            'description' => Str::limit(trim($description), 191, ''),
            'document_date' => now()->toDateString(),
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => (string) $path,
            'disk' => 'local',
            'mime_type' => (string) ($file->getClientMimeType() ?: 'application/octet-stream'),
            'size_bytes' => (int) ($file->getSize() ?: 0),
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function buildNoteHash(string $code, int $recordId, int $actorId, string $signedAtIso, array $payload): string
    {
        return ClinicallyImmutable::computeSignatureHash([
            'code' => $code,
            'record_id' => $recordId,
            'author_id' => $actorId,
            'signed_at' => $signedAtIso,
            'title' => (string) ($payload['title'] ?? ''),
            'subjective' => (string) ($payload['subjective'] ?? ''),
            'objective' => (string) ($payload['objective'] ?? ''),
            'assessment' => (string) ($payload['assessment'] ?? ''),
            'plan' => (string) ($payload['plan'] ?? ''),
            'diagnosis_code' => (string) ($payload['diagnosis_code'] ?? ''),
        ]);
    }

    private function generateUniqueCode(string $table, string $column, string $prefix): string
    {
        $base = $prefix.'-'.now()->format('Y').'-';
        $count = DB::table($table)->count() + 1;

        do {
            $code = $base.str_pad((string) $count, 5, '0', STR_PAD_LEFT);
            $exists = DB::table($table)->where($column, $code)->exists();
            $count++;
        } while ($exists);

        return $code;
    }

    private function resolveRoleSlug(User $actor): string
    {
        $actor->loadMissing('activeRole');

        return ($actor->activeRole ?? $actor->primaryRole())?->slug ?? 'unknown';
    }

    private function resolveDoctorIdForUser(User $actor): ?int
    {
        $id = Doctor::query()->where('user_id', $actor->id)->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function nullableTrim(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function nullableRichText(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        return RichTextSanitizer::sanitize($value);
    }
}
