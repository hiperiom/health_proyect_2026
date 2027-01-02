<?php

declare(strict_types=1);

use App\Enums\ClinicalActivityType;
use App\Enums\ClinicalNoteType;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\DiagnosticOrderStatus;
use App\Enums\DiagnosticOrderType;
use App\Enums\DiagnosticValidationStatus;
use App\Enums\MedicalHistoryCategory;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('medical_records')) {
            return;
        }

        $now = now();

        // 1. Backfill patient_allergies & medical_histories from legacy medical_records columns
        $records = DB::table('medical_records')->get();

        foreach ($records as $record) {
            $allergies = is_string($record->allergies) ? json_decode($record->allergies, true) : $record->allergies;

            if (is_array($allergies) && Schema::hasTable('patient_allergies')) {
                foreach ($allergies as $substance) {
                    $clean = trim((string) $substance);
                    if ($clean === '') {
                        continue;
                    }

                    $exists = DB::table('patient_allergies')
                        ->where('medical_record_id', $record->id)
                        ->where('substance', $clean)
                        ->exists();

                    if (! $exists) {
                        DB::table('patient_allergies')->insert([
                            'medical_record_id' => $record->id,
                            'substance' => mb_substr($clean, 0, 160),
                            'category' => 'medication',
                            'criticality' => 'high',
                            'clinical_status' => 'active',
                            'recorded_by_user_id' => $record->opened_by_user_id,
                            'recorded_at' => $record->opened_at ?? $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            if (Schema::hasTable('medical_histories')) {
                $legacyHistories = [
                    [
                        'category' => MedicalHistoryCategory::Pathological->value,
                        'title' => 'Antecedentes Médicos / Patológicos',
                        'content' => $record->medical_history,
                        'suffix' => 'PAT',
                    ],
                    [
                        'category' => MedicalHistoryCategory::Surgical->value,
                        'title' => 'Antecedentes Quirúrgicos',
                        'content' => $record->surgical_history,
                        'suffix' => 'QUI',
                    ],
                    [
                        'category' => MedicalHistoryCategory::Family->value,
                        'title' => 'Antecedentes Familiares',
                        'content' => $record->family_history,
                        'suffix' => 'FAM',
                    ],
                ];

                foreach ($legacyHistories as $item) {
                    $text = is_string($item['content']) ? trim($item['content']) : '';
                    if ($text === '') {
                        continue;
                    }

                    $code = sprintf('HIS-LEG-%s-%05d', $item['suffix'], (int) $record->id);
                    if (DB::table('medical_histories')->where('history_code', $code)->exists()) {
                        continue;
                    }

                    $signedAt = $record->opened_at ?? $now;
                    DB::table('medical_histories')->insert([
                        'history_code' => $code,
                        'medical_record_id' => $record->id,
                        'category' => $item['category'],
                        'title' => $item['title'],
                        'description' => $text,
                        'status' => ClinicalRecordStatus::Signed->value,
                        'visibility' => ClinicalVisibility::PatientVisible->value,
                        'author_user_id' => $record->opened_by_user_id,
                        'signed_at' => $signedAt,
                        'signed_by_user_id' => $record->opened_by_user_id,
                        'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                            'code' => $code,
                            'record_id' => (int) $record->id,
                            'category' => $item['category'],
                            'description' => $text,
                        ]),
                        'occurred_at' => $signedAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // 2. Backfill clinical_notes, vital_signs, diagnostic_reports from clinical_activities
        if (Schema::hasTable('clinical_activities')) {
            $activities = DB::table('clinical_activities')->whereNull('deleted_at')->get();

            foreach ($activities as $act) {
                $occurredAt = $act->occurred_at ?? $act->created_at ?? $now;

                if ($act->activity_type === ClinicalActivityType::LabExam->value) {
                    if (! Schema::hasTable('diagnostic_reports')) {
                        continue;
                    }

                    $orderCode = 'LAB-LEG-'.str_pad((string) $act->id, 6, '0', STR_PAD_LEFT);
                    if (DB::table('diagnostic_reports')->where('order_code', $orderCode)->exists()) {
                        continue;
                    }

                    $flag = $act->lab_flag ?: 'normal';
                    $releasedAt = $flag === 'critical' ? null : $occurredAt;

                    DB::table('diagnostic_reports')->insert([
                        'order_code' => $orderCode,
                        'medical_record_id' => $act->medical_record_id,
                        'clinical_episode_id' => $act->clinical_episode_id,
                        'appointment_booking_id' => $act->appointment_booking_id,
                        'medical_specialty_id' => $act->medical_specialty_id,
                        'ordered_by_doctor_id' => $act->doctor_id,
                        'order_type' => DiagnosticOrderType::Laboratory->value,
                        'test_name' => $act->lab_test_name ?: $act->title,
                        'order_status' => DiagnosticOrderStatus::Final->value,
                        'result_summary' => $act->lab_result_summary,
                        'reference_range' => $act->lab_reference_range,
                        'abnormal_flag' => $flag,
                        'source' => 'institutional',
                        'validation_status' => DiagnosticValidationStatus::NotRequired->value,
                        'released_to_patient_at' => $releasedAt,
                        'status' => ClinicalRecordStatus::Signed->value,
                        'visibility' => ClinicalVisibility::PatientVisible->value,
                        'author_user_id' => $act->performed_by_user_id,
                        'signed_at' => $occurredAt,
                        'signed_by_user_id' => $act->performed_by_user_id,
                        'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                            'code' => $orderCode,
                            'record_id' => (int) $act->medical_record_id,
                            'result_summary' => (string) ($act->lab_result_summary ?? ''),
                        ]),
                        'occurred_at' => $occurredAt,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                } elseif (Schema::hasTable('clinical_notes')) {
                    $noteCode = 'NOT-LEG-'.str_pad((string) $act->id, 6, '0', STR_PAD_LEFT);
                    if (! DB::table('clinical_notes')->where('note_code', $noteCode)->exists()) {
                        $noteType = match ($act->activity_type) {
                            ClinicalActivityType::EmergencyAttention->value => ClinicalNoteType::EmergencyNote->value,
                            ClinicalActivityType::SpecialistReferral->value => ClinicalNoteType::Interconsultation->value,
                            default => ClinicalNoteType::SoapEvolution->value,
                        };

                        DB::table('clinical_notes')->insert([
                            'note_code' => $noteCode,
                            'medical_record_id' => $act->medical_record_id,
                            'clinical_episode_id' => $act->clinical_episode_id,
                            'appointment_booking_id' => $act->appointment_booking_id,
                            'note_type' => $noteType,
                            'title' => $act->title,
                            'medical_specialty_id' => $act->medical_specialty_id,
                            'doctor_id' => $act->doctor_id,
                            'ambulatory_id' => $act->ambulatory_id,
                            'subjective' => $act->subjective,
                            'objective' => $act->objective,
                            'assessment' => $act->assessment,
                            'plan' => $act->plan,
                            'coding_system' => 'ICD-11',
                            'diagnosis_code' => $act->diagnosis_code,
                            'diagnosis_name' => $act->diagnosis_name,
                            'status' => ClinicalRecordStatus::Signed->value,
                            'visibility' => ClinicalVisibility::PatientVisible->value,
                            'author_user_id' => $act->performed_by_user_id,
                            'signed_at' => $occurredAt,
                            'signed_by_user_id' => $act->performed_by_user_id,
                            'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                                'code' => $noteCode,
                                'record_id' => (int) $act->medical_record_id,
                                'assessment' => (string) ($act->assessment ?? ''),
                                'plan' => (string) ($act->plan ?? ''),
                            ]),
                            'occurred_at' => $occurredAt,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                // Backfill vital_signs if vitals JSON is present
                $vitals = is_string($act->vitals) ? json_decode($act->vitals, true) : $act->vitals;
                if (is_array($vitals) && $vitals !== [] && Schema::hasTable('vital_signs')) {
                    $vitalCode = 'VIT-LEG-'.str_pad((string) $act->id, 6, '0', STR_PAD_LEFT);
                    if (! DB::table('vital_signs')->where('record_code', $vitalCode)->exists()) {
                        $systolic = null;
                        $diastolic = null;
                        if (isset($vitals['blood_pressure']) && preg_match('/(\d{2,3})\s*\/\s*(\d{2,3})/', (string) $vitals['blood_pressure'], $bpMatches) === 1) {
                            $systolic = (int) $bpMatches[1];
                            $diastolic = (int) $bpMatches[2];
                        }

                        DB::table('vital_signs')->insert([
                            'record_code' => $vitalCode,
                            'medical_record_id' => $act->medical_record_id,
                            'clinical_episode_id' => $act->clinical_episode_id,
                            'appointment_booking_id' => $act->appointment_booking_id,
                            'weight_kg' => isset($vitals['weight_kg']) ? (float) $vitals['weight_kg'] : null,
                            'systolic_bp' => $systolic,
                            'diastolic_bp' => $diastolic,
                            'heart_rate' => isset($vitals['heart_rate']) ? (int) $vitals['heart_rate'] : null,
                            'respiratory_rate' => isset($vitals['resp_rate'])
                                ? (int) $vitals['resp_rate']
                                : (isset($vitals['respiratory_rate']) ? (int) $vitals['respiratory_rate'] : null),
                            'temperature_c' => isset($vitals['temperature']) ? (float) $vitals['temperature'] : null,
                            'spo2' => isset($vitals['spo2']) ? (int) $vitals['spo2'] : null,
                            'glucose_mg_dl' => isset($vitals['glucose']) ? (float) $vitals['glucose'] : null,
                            'status' => ClinicalRecordStatus::Signed->value,
                            'visibility' => ClinicalVisibility::PatientVisible->value,
                            'author_user_id' => $act->performed_by_user_id,
                            'signed_at' => $occurredAt,
                            'signed_by_user_id' => $act->performed_by_user_id,
                            'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                                'code' => $vitalCode,
                                'record_id' => (int) $act->medical_record_id,
                                'systolic_bp' => $systolic,
                                'diastolic_bp' => $diastolic,
                            ]),
                            'measured_at' => $occurredAt,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
        }

        // 3. Link existing appointment_bookings to existing medical_records
        if (Schema::hasTable('appointment_bookings') && Schema::hasColumn('appointment_bookings', 'medical_record_id')) {
            $bookings = DB::table('appointment_bookings')
                ->whereNull('medical_record_id')
                ->get(['id', 'patient_user_id']);

            foreach ($bookings as $booking) {
                $mrId = DB::table('medical_records')
                    ->where('patient_user_id', $booking->patient_user_id)
                    ->value('id');

                if ($mrId !== null) {
                    DB::table('appointment_bookings')
                        ->where('id', $booking->id)
                        ->update(['medical_record_id' => $mrId]);
                }
            }
        }
    }

    public function down(): void
    {
        // Non-destructive backfill migration; data rollback is handled by dropping target tables.
    }
};
