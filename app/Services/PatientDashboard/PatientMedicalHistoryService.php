<?php

declare(strict_types=1);

namespace App\Services\PatientDashboard;

use App\Actions\MedicalRecord\EnsurePatientMedicalRecordAction;
use App\Contracts\ClinicalAuditServiceInterface;
use App\Contracts\PatientMedicalHistoryServiceInterface;
use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\MedicalHistoryCategory;
use App\Models\Concerns\ClinicallyImmutable;
use App\Models\MedicalHistory;
use App\Models\MedicalRecord;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

class PatientMedicalHistoryService implements PatientMedicalHistoryServiceInterface
{
    public function __construct(
        protected EnsurePatientMedicalRecordAction $ensureMedicalRecord,
        protected ClinicalAuditServiceInterface $auditService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getStructuredAntecedentsForPatient(int $patientUserId): array
    {
        if (! Schema::hasTable('medical_records')) {
            return $this->emptyPayload();
        }

        $record = MedicalRecord::query()
            ->where('patient_user_id', $patientUserId)
            ->first();

        if ($record === null) {
            return $this->emptyPayload();
        }

        $allergies = [];
        if (Schema::hasTable('patient_allergies')) {
            $allergies = PatientAllergy::query()
                ->where('medical_record_id', $record->id)
                ->where('clinical_status', 'active')
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (PatientAllergy $item): array => $this->serializeAllergy($item))
                ->values()
                ->all();
        }

        $conditions = [];
        if (Schema::hasTable('patient_conditions')) {
            $conditions = PatientCondition::query()
                ->where('medical_record_id', $record->id)
                ->where('clinical_status', 'active')
                ->orderByDesc('is_pinned_alert')
                ->orderByDesc('id')
                ->get()
                ->map(fn (PatientCondition $item): array => $this->serializeCondition($item))
                ->values()
                ->all();
        }

        $surgeries = [];
        $hospitalizations = [];
        $medications = [];

        if (Schema::hasTable('medical_histories')) {
            $histories = MedicalHistory::query()
                ->with('signedBy:id,name')
                ->where('medical_record_id', $record->id)
                ->whereIn('category', [
                    MedicalHistoryCategory::Surgical->value,
                    MedicalHistoryCategory::Hospitalization->value,
                    MedicalHistoryCategory::Pharmacological->value,
                ])
                ->orderByDesc('event_date')
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->get();

            foreach ($histories as $item) {
                $serialized = $this->serializeHistory($item);
                match ($item->category) {
                    MedicalHistoryCategory::Surgical => $surgeries[] = $serialized,
                    MedicalHistoryCategory::Hospitalization => $hospitalizations[] = $serialized,
                    MedicalHistoryCategory::Pharmacological => $medications[] = $serialized,
                    default => null,
                };
            }
        }

        $pendingValidation = 0;
        foreach ([$allergies, $conditions, $surgeries, $hospitalizations, $medications] as $group) {
            foreach ($group as $row) {
                if (! $row['is_verified_by_doctor']) {
                    $pendingValidation++;
                }
            }
        }

        $total = count($allergies) + count($conditions) + count($surgeries) + count($hospitalizations) + count($medications);

        return [
            'medical_record_id' => (int) $record->id,
            'mrn' => (string) $record->mrn,
            'allergies' => $allergies,
            'conditions' => $conditions,
            'surgeries' => $surgeries,
            'hospitalizations' => $hospitalizations,
            'medications' => $medications,
            'summary' => [
                'allergies' => count($allergies),
                'conditions' => count($conditions),
                'surgeries' => count($surgeries),
                'hospitalizations' => count($hospitalizations),
                'medications' => count($medications),
                'total' => $total,
                'pendingValidation' => $pendingValidation,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildClinicalSnapshotForPatient(int $patientUserId): array
    {
        $structured = $this->getStructuredAntecedentsForPatient($patientUserId);

        return array_merge($structured, [
            'allergy_names' => array_values(array_map(
                static fn (array $item): string => (string) $item['substance'],
                $structured['allergies'],
            )),
            'condition_names' => array_values(array_map(
                static fn (array $item): string => (string) $item['display_name'],
                $structured['conditions'],
            )),
            'surgery_titles' => array_values(array_map(
                static fn (array $item): string => (string) $item['title'],
                $structured['surgeries'],
            )),
            'hospitalization_titles' => array_values(array_map(
                static fn (array $item): string => (string) $item['title'],
                $structured['hospitalizations'],
            )),
            'medication_titles' => array_values(array_map(
                static fn (array $item): string => (string) $item['title'],
                $structured['medications'],
            )),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function storePatientAllergy(User $patient, User $actor, array $data): PatientAllergy
    {
        return DB::transaction(function () use ($patient, $actor, $data): PatientAllergy {
            $record = $this->ensureMedicalRecord->execute((int) $patient->id, $actor);

            $allergy = PatientAllergy::query()->create([
                'medical_record_id' => $record->id,
                'substance' => trim((string) $data['substance']),
                'category' => (string) ($data['category'] ?? 'medication'),
                'criticality' => (string) ($data['criticality'] ?? 'high'),
                'reaction' => $this->nullableTrim($data['reaction'] ?? null),
                'clinical_status' => 'active',
                'recorded_by_user_id' => $actor->id,
                'recorded_by_role' => 'paciente',
                'recorded_at' => now(),
            ]);

            $this->syncRecordSummaryFields($record);

            $this->auditService->record(
                action: 'patient_reported_allergy_created',
                record: $record,
                auditable: $allergy,
                actor: $actor,
                context: [
                    'substance' => $allergy->substance,
                    'category' => $allergy->category,
                    'criticality' => $allergy->criticality,
                ],
            );

            return $allergy;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePatientAllergy(User $patient, User $actor, int $id, array $data): PatientAllergy
    {
        return DB::transaction(function () use ($patient, $actor, $id, $data): PatientAllergy {
            $record = $this->findPatientMedicalRecordOrFail($patient);

            $allergy = PatientAllergy::query()
                ->where('medical_record_id', $record->id)
                ->findOrFail($id);

            abort_if(
                $allergy->recorded_by_role !== 'paciente',
                403,
                'Este registro ya fue verificado o creado por personal médico y no puede modificarse.',
            );

            $allergy->fill([
                'substance' => trim((string) $data['substance']),
                'category' => (string) ($data['category'] ?? $allergy->category),
                'criticality' => (string) ($data['criticality'] ?? $allergy->criticality),
                'reaction' => $this->nullableTrim($data['reaction'] ?? null),
            ]);
            $allergy->save();

            $this->syncRecordSummaryFields($record);

            $this->auditService->record(
                action: 'patient_reported_allergy_updated',
                record: $record,
                auditable: $allergy,
                actor: $actor,
                context: ['substance' => $allergy->substance],
            );

            return $allergy;
        });
    }

    public function deactivatePatientAllergy(User $patient, User $actor, int $id): void
    {
        DB::transaction(function () use ($patient, $actor, $id): void {
            $record = $this->findPatientMedicalRecordOrFail($patient);

            $allergy = PatientAllergy::query()
                ->where('medical_record_id', $record->id)
                ->findOrFail($id);

            abort_if(
                $allergy->recorded_by_role !== 'paciente',
                403,
                'Este registro ya fue verificado o creado por personal médico y no puede eliminarse.',
            );

            $allergy->clinical_status = 'inactive';
            $allergy->save();

            $this->syncRecordSummaryFields($record);

            $this->auditService->record(
                action: 'patient_reported_allergy_removed',
                record: $record,
                auditable: $allergy,
                actor: $actor,
                context: ['substance' => $allergy->substance],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function storePatientCondition(User $patient, User $actor, array $data): PatientCondition
    {
        return DB::transaction(function () use ($patient, $actor, $data): PatientCondition {
            $record = $this->ensureMedicalRecord->execute((int) $patient->id, $actor);

            $condition = PatientCondition::query()->create([
                'medical_record_id' => $record->id,
                'coding_system' => 'ICD-11',
                'code' => null,
                'display_name' => trim((string) $data['display_name']),
                'category' => (string) ($data['category'] ?? 'chronic'),
                'severity' => $this->nullableTrim($data['severity'] ?? null),
                'clinical_status' => 'active',
                'is_pinned_alert' => filter_var($data['is_pinned_alert'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'onset_date' => $this->nullableDate($data['onset_date'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'recorded_by_user_id' => $actor->id,
                'recorded_by_role' => 'paciente',
            ]);

            $this->auditService->record(
                action: 'patient_reported_condition_created',
                record: $record,
                auditable: $condition,
                actor: $actor,
                context: ['display_name' => $condition->display_name, 'category' => $condition->category],
            );

            return $condition;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePatientCondition(User $patient, User $actor, int $id, array $data): PatientCondition
    {
        return DB::transaction(function () use ($patient, $actor, $id, $data): PatientCondition {
            $record = $this->findPatientMedicalRecordOrFail($patient);

            $condition = PatientCondition::query()
                ->where('medical_record_id', $record->id)
                ->findOrFail($id);

            abort_if(
                $condition->recorded_by_role !== 'paciente',
                403,
                'Este registro ya fue verificado o creado por personal médico y no puede modificarse.',
            );

            $condition->fill([
                'display_name' => trim((string) $data['display_name']),
                'category' => (string) ($data['category'] ?? $condition->category),
                'severity' => $this->nullableTrim($data['severity'] ?? null),
                'onset_date' => $this->nullableDate($data['onset_date'] ?? null),
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ]);
            $condition->save();

            $this->auditService->record(
                action: 'patient_reported_condition_updated',
                record: $record,
                auditable: $condition,
                actor: $actor,
                context: ['display_name' => $condition->display_name],
            );

            return $condition;
        });
    }

    public function deactivatePatientCondition(User $patient, User $actor, int $id): void
    {
        DB::transaction(function () use ($patient, $actor, $id): void {
            $record = $this->findPatientMedicalRecordOrFail($patient);

            $condition = PatientCondition::query()
                ->where('medical_record_id', $record->id)
                ->findOrFail($id);

            abort_if(
                $condition->recorded_by_role !== 'paciente',
                403,
                'Este registro ya fue verificado o creado por personal médico y no puede eliminarse.',
            );

            $condition->clinical_status = 'inactive';
            $condition->save();

            $this->auditService->record(
                action: 'patient_reported_condition_removed',
                record: $record,
                auditable: $condition,
                actor: $actor,
                context: ['display_name' => $condition->display_name],
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function storePatientHistoryEntry(User $patient, User $actor, string $type, array $data): MedicalHistory
    {
        $category = $this->resolveHistoryCategory($type);

        return DB::transaction(function () use ($patient, $actor, $category, $data): MedicalHistory {
            $record = $this->ensureMedicalRecord->execute((int) $patient->id, $actor);
            $eventDate = $this->nullableDate($data['event_date'] ?? null);
            $code = $this->generateHistoryCode();

            $entry = MedicalHistory::query()->create([
                'history_code' => $code,
                'medical_record_id' => $record->id,
                'category' => $category,
                'title' => trim((string) $data['title']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'event_date' => $eventDate,
                'status' => ClinicalRecordStatus::Draft,
                'visibility' => ClinicalVisibility::PatientVisible,
                'author_user_id' => $actor->id,
                'author_role_slug' => 'paciente',
                'signed_at' => null,
                'signed_by_user_id' => null,
                'signature_hash' => null,
                'occurred_at' => $eventDate ?? now(),
            ]);

            $this->syncRecordSummaryFields($record);

            $this->auditService->record(
                action: 'patient_reported_history_created',
                record: $record,
                auditable: $entry,
                actor: $actor,
                context: [
                    'history_code' => $entry->history_code,
                    'category' => $category->value,
                ],
            );

            return $entry;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePatientHistoryEntry(User $patient, User $actor, string $type, int $id, array $data): MedicalHistory
    {
        $category = $this->resolveHistoryCategory($type);

        return DB::transaction(function () use ($patient, $actor, $category, $id, $data): MedicalHistory {
            $record = $this->findPatientMedicalRecordOrFail($patient);

            $entry = MedicalHistory::query()
                ->where('medical_record_id', $record->id)
                ->where('category', $category->value)
                ->findOrFail($id);

            abort_if(
                $entry->author_role_slug !== 'paciente' || $entry->signed_at !== null,
                403,
                'Este registro ya fue verificado o creado por personal médico y no puede modificarse.',
            );

            $eventDate = $this->nullableDate($data['event_date'] ?? null);
            $entry->fill([
                'title' => trim((string) $data['title']),
                'description' => $this->nullableTrim($data['description'] ?? null),
                'event_date' => $eventDate,
                'occurred_at' => $eventDate ?? $entry->occurred_at,
            ]);
            $entry->save();

            $this->syncRecordSummaryFields($record);

            $this->auditService->record(
                action: 'patient_reported_history_updated',
                record: $record,
                auditable: $entry,
                actor: $actor,
                context: ['history_code' => $entry->history_code, 'category' => $category->value],
            );

            return $entry;
        });
    }

    public function deletePatientHistoryEntry(User $patient, User $actor, string $type, int $id): void
    {
        $category = $this->resolveHistoryCategory($type);

        DB::transaction(function () use ($patient, $actor, $category, $id): void {
            $record = $this->findPatientMedicalRecordOrFail($patient);

            $entry = MedicalHistory::query()
                ->where('medical_record_id', $record->id)
                ->where('category', $category->value)
                ->findOrFail($id);

            abort_if(
                $entry->author_role_slug !== 'paciente' || $entry->signed_at !== null,
                403,
                'Este registro ya fue verificado o creado por personal médico y no puede eliminarse.',
            );

            $historyCode = $entry->history_code;
            $entry->delete();

            $this->syncRecordSummaryFields($record);

            $this->auditService->record(
                action: 'patient_reported_history_deleted',
                record: $record,
                actor: $actor,
                context: ['history_code' => $historyCode, 'category' => $category->value],
            );
        });
    }

    public function validatePatientReportedItem(User $doctor, MedicalRecord $record, string $type, int $id): void
    {
        DB::transaction(function () use ($doctor, $record, $type, $id): void {
            if ($type === 'allergy') {
                $allergy = PatientAllergy::query()
                    ->where('medical_record_id', $record->id)
                    ->findOrFail($id);

                if ($allergy->recorded_by_role === 'paciente') {
                    $allergy->recorded_by_role = 'doctor';
                    $allergy->save();

                    $this->auditService->record(
                        action: 'patient_reported_allergy_validated',
                        record: $record,
                        auditable: $allergy,
                        actor: $doctor,
                        context: [
                            'substance' => $allergy->substance,
                            'validated_by_user_id' => $doctor->id,
                        ],
                    );
                }

                $this->syncRecordSummaryFields($record);

                return;
            }

            if ($type === 'condition') {
                $condition = PatientCondition::query()
                    ->where('medical_record_id', $record->id)
                    ->findOrFail($id);

                if ($condition->recorded_by_role === 'paciente') {
                    $condition->recorded_by_role = 'doctor';
                    $condition->save();

                    $this->auditService->record(
                        action: 'patient_reported_condition_validated',
                        record: $record,
                        auditable: $condition,
                        actor: $doctor,
                        context: [
                            'display_name' => $condition->display_name,
                            'validated_by_user_id' => $doctor->id,
                        ],
                    );
                }

                return;
            }

            $category = $this->resolveHistoryCategory($type);
            $entry = MedicalHistory::query()
                ->where('medical_record_id', $record->id)
                ->where('category', $category->value)
                ->findOrFail($id);

            if ($entry->signed_at === null) {
                $signedAt = now();
                $entry->fill([
                    'status' => ClinicalRecordStatus::Signed,
                    'signed_at' => $signedAt,
                    'signed_by_user_id' => $doctor->id,
                    'signature_hash' => ClinicallyImmutable::computeSignatureHash([
                        'code' => $entry->history_code,
                        'record_id' => $record->id,
                        'category' => $entry->category->value,
                        'title' => $entry->title,
                        'signed_at' => $signedAt->toIso8601String(),
                    ]),
                ]);
                $entry->save();

                $this->auditService->record(
                    action: 'patient_reported_history_validated',
                    record: $record,
                    auditable: $entry,
                    actor: $doctor,
                    context: [
                        'history_code' => $entry->history_code,
                        'category' => $entry->category->value,
                        'validated_by_user_id' => $doctor->id,
                    ],
                );
            }

            $this->syncRecordSummaryFields($record);
        });
    }

    public function syncRecordSummaryFields(MedicalRecord $record): void
    {
        $updates = [];

        if (Schema::hasTable('patient_allergies')) {
            $allergyNames = PatientAllergy::query()
                ->where('medical_record_id', $record->id)
                ->where('clinical_status', 'active')
                ->orderBy('id')
                ->pluck('substance')
                ->map(static fn (string $v): string => trim($v))
                ->filter(static fn (string $v): bool => $v !== '')
                ->unique(static fn (string $v): string => mb_strtolower($v))
                ->values()
                ->all();

            $updates['allergies'] = $allergyNames !== [] ? $allergyNames : null;
        }

        if (Schema::hasTable('medical_histories')) {
            $medications = MedicalHistory::query()
                ->where('medical_record_id', $record->id)
                ->where('category', MedicalHistoryCategory::Pharmacological->value)
                ->orderBy('id')
                ->get(['title', 'description'])
                ->map(static function (MedicalHistory $item): string {
                    $title = trim($item->title);
                    $desc = trim((string) ($item->description ?? ''));

                    return $desc !== '' ? "{$title} ({$desc})" : $title;
                })
                ->filter(static fn (string $v): bool => $v !== '')
                ->unique(static fn (string $v): string => mb_strtolower($v))
                ->values()
                ->all();

            $updates['chronic_medications'] = $medications !== [] ? $medications : null;

            $surgeries = MedicalHistory::query()
                ->where('medical_record_id', $record->id)
                ->where('category', MedicalHistoryCategory::Surgical->value)
                ->orderByDesc('event_date')
                ->orderByDesc('id')
                ->get(['title', 'event_date'])
                ->map(static function (MedicalHistory $item): string {
                    $title = trim($item->title);
                    $year = $item->event_date?->format('Y');

                    return $year !== null ? "{$title} ({$year})" : $title;
                })
                ->filter(static fn (string $v): bool => $v !== '')
                ->values()
                ->all();

            $updates['surgical_history'] = $surgeries !== [] ? implode('; ', $surgeries) : null;
        }

        if ($updates !== []) {
            $record->forceFill($updates)->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeAllergy(PatientAllergy $item): array
    {
        $categoryLabels = [
            'medication' => 'Medicamento',
            'food' => 'Alimento',
            'environment' => 'Ambiental',
            'latex' => 'Látex',
            'other' => 'Otra',
        ];
        $criticalityLabels = [
            'low' => 'Leve',
            'medium' => 'Moderada',
            'high' => 'Alta / Severa',
        ];

        $isPatientReported = $item->recorded_by_role === 'paciente';

        return [
            'id' => (int) $item->id,
            'substance' => (string) $item->substance,
            'category' => (string) $item->category,
            'category_label' => $categoryLabels[$item->category] ?? ucfirst((string) $item->category),
            'criticality' => (string) $item->criticality,
            'criticality_label' => $criticalityLabels[$item->criticality] ?? ucfirst((string) $item->criticality),
            'reaction' => $item->reaction,
            'clinical_status' => (string) $item->clinical_status,
            'recorded_by_role' => $item->recorded_by_role,
            'recorded_at' => $item->recorded_at?->toIso8601String(),
            'is_verified_by_doctor' => ! $isPatientReported,
            'can_patient_manage' => $isPatientReported,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeCondition(PatientCondition $item): array
    {
        $categoryLabels = [
            'chronic' => 'Crónica',
            'preexisting' => 'Preexistente',
            'genetic' => 'Hereditaria / Genética',
            'other' => 'Otra',
        ];
        $severityLabels = [
            'mild' => 'Leve',
            'moderate' => 'Moderada',
            'severe' => 'Severa',
        ];

        $isPatientReported = $item->recorded_by_role === 'paciente';
        $onsetDate = $item->onset_date !== null
            ? CarbonImmutable::instance($item->onset_date)
            : null;

        return [
            'id' => (int) $item->id,
            'display_name' => (string) $item->display_name,
            'category' => (string) $item->category,
            'category_label' => $categoryLabels[$item->category] ?? ucfirst((string) $item->category),
            'severity' => $item->severity,
            'severity_label' => $item->severity !== null
                ? ($severityLabels[$item->severity] ?? ucfirst($item->severity))
                : null,
            'onset_date' => $onsetDate?->toDateString(),
            'onset_date_formatted' => $this->formatSpanishDate($onsetDate),
            'notes' => $item->notes,
            'clinical_status' => (string) $item->clinical_status,
            'is_pinned_alert' => (bool) $item->is_pinned_alert,
            'recorded_by_role' => $item->recorded_by_role,
            'is_verified_by_doctor' => ! $isPatientReported,
            'can_patient_manage' => $isPatientReported,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeHistory(MedicalHistory $item): array
    {
        $eventDate = $item->event_date !== null
            ? CarbonImmutable::instance($item->event_date)
            : null;
        $isVerified = $item->signed_at !== null;
        $canManage = $item->author_role_slug === 'paciente' && ! $isVerified;

        return [
            'id' => (int) $item->id,
            'history_code' => (string) $item->history_code,
            'category' => $item->category->value,
            'title' => (string) $item->title,
            'description' => $item->description,
            'event_date' => $eventDate?->toDateString(),
            'event_date_formatted' => $this->formatSpanishDate($eventDate),
            'status' => $item->status->value,
            'author_role_slug' => $item->author_role_slug,
            'signed_at' => $item->signed_at?->toIso8601String(),
            'signed_by_name' => $item->signedBy?->name,
            'is_verified_by_doctor' => $isVerified,
            'can_patient_manage' => $canManage,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyPayload(): array
    {
        return [
            'medical_record_id' => null,
            'mrn' => null,
            'allergies' => [],
            'conditions' => [],
            'surgeries' => [],
            'hospitalizations' => [],
            'medications' => [],
            'summary' => [
                'allergies' => 0,
                'conditions' => 0,
                'surgeries' => 0,
                'hospitalizations' => 0,
                'medications' => 0,
                'total' => 0,
                'pendingValidation' => 0,
            ],
        ];
    }

    private function findPatientMedicalRecordOrFail(User $patient): MedicalRecord
    {
        return MedicalRecord::query()
            ->where('patient_user_id', $patient->id)
            ->firstOrFail();
    }

    private function resolveHistoryCategory(string $type): MedicalHistoryCategory
    {
        return match ($type) {
            'surgery' => MedicalHistoryCategory::Surgical,
            'hospitalization' => MedicalHistoryCategory::Hospitalization,
            'medication' => MedicalHistoryCategory::Pharmacological,
            default => throw new InvalidArgumentException("Tipo de antecedente no soportado: {$type}"),
        };
    }

    private function generateHistoryCode(): string
    {
        $base = 'HIS-'.now()->format('Y').'-';
        $count = DB::table('medical_histories')->count() + 1;

        do {
            $code = $base.str_pad((string) $count, 5, '0', STR_PAD_LEFT);
            $exists = DB::table('medical_histories')->where('history_code', $code)->exists();
            $count++;
        } while ($exists);

        return $code;
    }

    private function formatSpanishDate(?CarbonImmutable $date): ?string
    {
        if ($date === null) {
            return null;
        }

        $localized = $date->locale('es');

        return $localized instanceof CarbonImmutable
            ? $localized->isoFormat('D MMM YYYY')
            : $date->isoFormat('D MMM YYYY');
    }

    private function nullableTrim(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function nullableDate(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
