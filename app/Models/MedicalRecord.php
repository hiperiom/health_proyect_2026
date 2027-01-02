<?php

namespace App\Models;

use App\Models\Concerns\ClinicallyImmutable;
use Database\Factories\MedicalRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $mrn
 * @property string $fhir_uuid
 * @property int $patient_user_id
 * @property string|null $blood_type
 * @property array<int, string>|null $allergies
 * @property string|null $medical_history
 * @property string|null $surgical_history
 * @property string|null $family_history
 * @property array<int, string>|null $chronic_medications
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_phone
 * @property string|null $emergency_contact_relationship
 * @property string $status
 * @property int|null $opened_by_user_id
 * @property Carbon|null $opened_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $patient
 * @property-read User|null $openedBy
 * @property-read Collection<int, ClinicalEpisode> $episodes
 * @property-read Collection<int, ClinicalActivity> $activities
 */
#[Fillable([
    'mrn',
    'fhir_uuid',
    'patient_user_id',
    'blood_type',
    'allergies',
    'medical_history',
    'surgical_history',
    'family_history',
    'chronic_medications',
    'emergency_contact_name',
    'emergency_contact_phone',
    'emergency_contact_relationship',
    'status',
    'opened_by_user_id',
    'opened_at',
])]
class MedicalRecord extends Model
{
    /** @use HasFactory<MedicalRecordFactory> */
    use ClinicallyImmutable, HasFactory, SoftDeletes;

    /**
     * @return list<string>
     */
    protected function immutableProtectedAttributes(): array
    {
        return ['mrn', 'fhir_uuid', 'patient_user_id'];
    }

    protected function neverDeletable(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'patient_user_id' => 'integer',
            'opened_by_user_id' => 'integer',
            'allergies' => 'array',
            'chronic_medications' => 'array',
            'opened_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    /**
     * @return HasMany<ClinicalEpisode, $this>
     */
    public function episodes(): HasMany
    {
        return $this->hasMany(ClinicalEpisode::class)->latest('opened_at');
    }

    /**
     * @return HasMany<ClinicalActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(ClinicalActivity::class)->latest('occurred_at');
    }

    /**
     * @return HasMany<PatientAllergy, $this>
     */
    public function structuredAllergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class)->latest('recorded_at');
    }

    /**
     * @return HasMany<PatientCondition, $this>
     */
    public function conditions(): HasMany
    {
        return $this->hasMany(PatientCondition::class)->latest('id');
    }

    /**
     * @return HasMany<MedicalHistory, $this>
     */
    public function medicalHistories(): HasMany
    {
        return $this->hasMany(MedicalHistory::class)->latest('occurred_at');
    }

    /**
     * @return HasMany<VitalSign, $this>
     */
    public function vitalSigns(): HasMany
    {
        return $this->hasMany(VitalSign::class)->latest('measured_at');
    }

    /**
     * @return HasMany<ClinicalNote, $this>
     */
    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class)->latest('occurred_at');
    }

    /**
     * @return HasMany<Prescription, $this>
     */
    public function prescriptions(): HasMany
    {
        return $this->hasMany(Prescription::class)->latest('issued_at');
    }

    /**
     * @return HasMany<DiagnosticReport, $this>
     */
    public function diagnosticReports(): HasMany
    {
        return $this->hasMany(DiagnosticReport::class)->latest('occurred_at');
    }

    /**
     * @return HasMany<HospitalAdmission, $this>
     */
    public function hospitalAdmissions(): HasMany
    {
        return $this->hasMany(HospitalAdmission::class)->latest('admitted_at');
    }

    /**
     * @return HasMany<ClinicalProcedure, $this>
     */
    public function clinicalProcedures(): HasMany
    {
        return $this->hasMany(ClinicalProcedure::class)->latest('performed_at');
    }

    /**
     * @return HasMany<ClinicalAddendum, $this>
     */
    public function addenda(): HasMany
    {
        return $this->hasMany(ClinicalAddendum::class)->latest('signed_at');
    }

    /**
     * @return HasMany<ClinicalAuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(ClinicalAuditLog::class)->latest('occurred_at');
    }
}
