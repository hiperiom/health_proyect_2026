<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Enums\DiagnosticOrderStatus;
use App\Enums\DiagnosticOrderType;
use App\Enums\DiagnosticValidationStatus;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $order_code
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property int|null $appointment_booking_id
 * @property int|null $medical_specialty_id
 * @property int|null $ordered_by_doctor_id
 * @property DiagnosticOrderType $order_type
 * @property string $test_name
 * @property string|null $loinc_code
 * @property DiagnosticOrderStatus $order_status
 * @property string|null $result_summary
 * @property string|null $reference_range
 * @property string|null $abnormal_flag
 * @property string|null $clinical_interpretation
 * @property string $source
 * @property DiagnosticValidationStatus $validation_status
 * @property int|null $validated_by_user_id
 * @property Carbon|null $validated_at
 * @property string|null $validation_notes
 * @property Carbon|null $released_to_patient_at
 * @property int|null $patient_document_id
 * @property ClinicalRecordStatus $status
 * @property ClinicalVisibility $visibility
 * @property int|null $author_user_id
 * @property string|null $author_role_slug
 * @property Carbon|null $signed_at
 * @property int|null $signed_by_user_id
 * @property string|null $signature_hash
 * @property Carbon|null $occurred_at
 */
#[Fillable([
    'order_code',
    'medical_record_id',
    'clinical_episode_id',
    'appointment_booking_id',
    'medical_specialty_id',
    'ordered_by_doctor_id',
    'order_type',
    'test_name',
    'loinc_code',
    'order_status',
    'result_summary',
    'reference_range',
    'abnormal_flag',
    'clinical_interpretation',
    'source',
    'validation_status',
    'validated_by_user_id',
    'validated_at',
    'validation_notes',
    'released_to_patient_at',
    'patient_document_id',
    'status',
    'visibility',
    'author_user_id',
    'author_role_slug',
    'signed_at',
    'signed_by_user_id',
    'signature_hash',
    'occurred_at',
])]
class DiagnosticReport extends Model
{
    use ClinicallyImmutable;

    protected $table = 'diagnostic_reports';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'appointment_booking_id' => 'integer',
            'medical_specialty_id' => 'integer',
            'ordered_by_doctor_id' => 'integer',
            'order_type' => DiagnosticOrderType::class,
            'order_status' => DiagnosticOrderStatus::class,
            'validation_status' => DiagnosticValidationStatus::class,
            'validated_by_user_id' => 'integer',
            'validated_at' => 'datetime',
            'released_to_patient_at' => 'datetime',
            'patient_document_id' => 'integer',
            'status' => ClinicalRecordStatus::class,
            'visibility' => ClinicalVisibility::class,
            'author_user_id' => 'integer',
            'signed_by_user_id' => 'integer',
            'signed_at' => 'datetime',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    protected function systemTransitionAllowedAttributes(): array
    {
        return [
            'status',
            'order_status',
            'validation_status',
            'validated_by_user_id',
            'validated_at',
            'validation_notes',
            'released_to_patient_at',
        ];
    }

    /**
     * @return BelongsTo<MedicalRecord, $this>
     */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class);
    }

    /**
     * @return BelongsTo<ClinicalEpisode, $this>
     */
    public function episode(): BelongsTo
    {
        return $this->belongsTo(ClinicalEpisode::class, 'clinical_episode_id');
    }

    /**
     * @return BelongsTo<MedicalSpecialty, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(MedicalSpecialty::class, 'medical_specialty_id');
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function orderedByDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'ordered_by_doctor_id');
    }

    /**
     * @return BelongsTo<PatientDocument, $this>
     */
    public function patientDocument(): BelongsTo
    {
        return $this->belongsTo(PatientDocument::class, 'patient_document_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    /**
     * @return MorphMany<ClinicalAddendum, $this>
     */
    public function addenda(): MorphMany
    {
        return $this->morphMany(ClinicalAddendum::class, 'amendable')->orderBy('signed_at');
    }
}
