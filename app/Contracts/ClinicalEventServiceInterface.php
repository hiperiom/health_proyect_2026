<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\ClinicalNote;
use App\Models\ClinicalProcedure;
use App\Models\DiagnosticReport;
use App\Models\HospitalAdmission;
use App\Models\MedicalHistory;
use App\Models\MedicalRecord;
use App\Models\PatientAllergy;
use App\Models\PatientCondition;
use App\Models\Prescription;
use App\Models\User;
use App\Models\VitalSign;
use Illuminate\Http\UploadedFile;

interface ClinicalEventServiceInterface
{
    /** @param array<string, mixed> $payload */
    public function storeClinicalNote(MedicalRecord $record, User $actor, array $payload): ClinicalNote;

    /** @param array<string, mixed> $payload */
    public function updateDraftClinicalNote(ClinicalNote $note, User $actor, array $payload): ClinicalNote;

    public function signClinicalNote(ClinicalNote $note, User $actor): ClinicalNote;

    /** @param array<string, mixed> $payload */
    public function storeVitalSigns(MedicalRecord $record, User $actor, array $payload): VitalSign;

    /** @param array<string, mixed> $payload */
    public function storePrescription(MedicalRecord $record, User $actor, array $payload): Prescription;

    public function signPrescription(Prescription $prescription, User $actor): Prescription;

    /** @param array<string, mixed> $payload */
    public function storeDiagnosticReport(MedicalRecord $record, User $actor, array $payload, ?UploadedFile $attachment = null): DiagnosticReport;

    /** @param array<string, mixed> $payload */
    public function updateDiagnosticReport(DiagnosticReport $report, User $actor, array $payload, ?UploadedFile $attachment = null): DiagnosticReport;

    /** @param array<string, mixed> $payload */
    public function storePatientContributedStudy(MedicalRecord $record, User $actor, array $payload, UploadedFile $file): DiagnosticReport;

    public function validatePatientStudy(DiagnosticReport $report, User $actor, string $decision, ?string $notes = null): DiagnosticReport;

    public function releaseDiagnosticReportToPatient(DiagnosticReport $report, User $actor): DiagnosticReport;

    /** @param array<string, mixed> $payload */
    public function storeMedicalHistory(MedicalRecord $record, User $actor, array $payload): MedicalHistory;

    /** @param array<string, mixed> $payload */
    public function storeAllergy(MedicalRecord $record, User $actor, array $payload): PatientAllergy;

    public function updateAllergyStatus(PatientAllergy $allergy, User $actor, string $status): PatientAllergy;

    /** @param array<string, mixed> $payload */
    public function storeCondition(MedicalRecord $record, User $actor, array $payload): PatientCondition;

    public function updateConditionStatus(PatientCondition $condition, User $actor, string $status): PatientCondition;

    /** @param array<string, mixed> $payload */
    public function storeHospitalAdmission(MedicalRecord $record, User $actor, array $payload): HospitalAdmission;

    public function signHospitalAdmission(HospitalAdmission $admission, User $actor): HospitalAdmission;

    /** @param array<string, mixed> $payload */
    public function storeClinicalProcedure(MedicalRecord $record, User $actor, array $payload): ClinicalProcedure;

    public function signClinicalProcedure(ClinicalProcedure $procedure, User $actor): ClinicalProcedure;
}
