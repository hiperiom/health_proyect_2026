<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\MedicalHistory;
use App\Models\MedicalRecord;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\User;

/**
 * @phpstan-type PatientAllergyItem array{
 *     id: int,
 *     substance: string,
 *     category: string,
 *     category_label: string,
 *     criticality: string,
 *     criticality_label: string,
 *     reaction: string|null,
 *     clinical_status: string,
 *     recorded_by_role: string|null,
 *     recorded_at: string|null,
 *     is_verified_by_doctor: bool,
 *     can_patient_manage: bool
 * }
 * @phpstan-type PatientConditionItem array{
 *     id: int,
 *     display_name: string,
 *     category: string,
 *     category_label: string,
 *     severity: string|null,
 *     severity_label: string|null,
 *     onset_date: string|null,
 *     onset_date_formatted: string|null,
 *     notes: string|null,
 *     clinical_status: string,
 *     is_pinned_alert: bool,
 *     recorded_by_role: string|null,
 *     is_verified_by_doctor: bool,
 *     can_patient_manage: bool
 * }
 * @phpstan-type PatientHistoryItem array{
 *     id: int,
 *     history_code: string,
 *     category: string,
 *     title: string,
 *     description: string|null,
 *     event_date: string|null,
 *     event_date_formatted: string|null,
 *     status: string,
 *     author_role_slug: string|null,
 *     signed_at: string|null,
 *     signed_by_name: string|null,
 *     is_verified_by_doctor: bool,
 *     can_patient_manage: bool
 * }
 * @phpstan-type PatientAntecedentsPayload array{
 *     medical_record_id: int|null,
 *     mrn: string|null,
 *     allergies: list<PatientAllergyItem>,
 *     conditions: list<PatientConditionItem>,
 *     surgeries: list<PatientHistoryItem>,
 *     hospitalizations: list<PatientHistoryItem>,
 *     medications: list<PatientHistoryItem>,
 *     summary: array{
 *         allergies: int,
 *         conditions: int,
 *         surgeries: int,
 *         hospitalizations: int,
 *         medications: int,
 *         total: int,
 *         pendingValidation: int
 *     }
 * }
 * @phpstan-type ClinicalAntecedentSnapshot array{
 *     medical_record_id: int|null,
 *     mrn: string|null,
 *     allergies: list<PatientAllergyItem>,
 *     conditions: list<PatientConditionItem>,
 *     surgeries: list<PatientHistoryItem>,
 *     hospitalizations: list<PatientHistoryItem>,
 *     medications: list<PatientHistoryItem>,
 *     allergy_names: list<string>,
 *     condition_names: list<string>,
 *     surgery_titles: list<string>,
 *     hospitalization_titles: list<string>,
 *     medication_titles: list<string>,
 *     summary: array{
 *         allergies: int,
 *         conditions: int,
 *         surgeries: int,
 *         hospitalizations: int,
 *         medications: int,
 *         total: int,
 *         pendingValidation: int
 *     }
 * }
 */
interface PatientMedicalHistoryServiceInterface
{
    /**
     * @return PatientAntecedentsPayload
     */
    public function getStructuredAntecedentsForPatient(int $patientUserId): array;

    /**
     * @return ClinicalAntecedentSnapshot
     */
    public function buildClinicalSnapshotForPatient(int $patientUserId): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function storePatientAllergy(User $patient, User $actor, array $data): PatientAllergy;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePatientAllergy(User $patient, User $actor, int $id, array $data): PatientAllergy;

    public function deactivatePatientAllergy(User $patient, User $actor, int $id): void;

    /**
     * @param  array<string, mixed>  $data
     */
    public function storePatientCondition(User $patient, User $actor, array $data): PatientCondition;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePatientCondition(User $patient, User $actor, int $id, array $data): PatientCondition;

    public function deactivatePatientCondition(User $patient, User $actor, int $id): void;

    /**
     * @param  array<string, mixed>  $data
     */
    public function storePatientHistoryEntry(User $patient, User $actor, string $type, array $data): MedicalHistory;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updatePatientHistoryEntry(User $patient, User $actor, string $type, int $id, array $data): MedicalHistory;

    public function deletePatientHistoryEntry(User $patient, User $actor, string $type, int $id): void;

    public function validatePatientReportedItem(User $doctor, MedicalRecord $record, string $type, int $id): void;

    public function syncRecordSummaryFields(MedicalRecord $record): void;
}
