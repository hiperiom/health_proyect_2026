<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $procedure_code
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property int|null $hospital_admission_id
 * @property int|null $medical_specialty_id
 * @property int|null $surgeon_doctor_id
 * @property string $procedure_name
 * @property string|null $procedure_code_std
 * @property string|null $anesthesia_type
 * @property string|null $operative_note
 * @property string|null $findings
 * @property string|null $complications
 * @property string|null $post_op_instructions
 * @property Carbon|null $performed_at
 * @property ClinicalRecordStatus $status
 * @property ClinicalVisibility $visibility
 * @property int|null $author_user_id
 * @property string|null $author_role_slug
 * @property Carbon|null $signed_at
 * @property int|null $signed_by_user_id
 * @property string|null $signature_hash
 */
#[Fillable([
    'procedure_code',
    'medical_record_id',
    'clinical_episode_id',
    'hospital_admission_id',
    'medical_specialty_id',
    'surgeon_doctor_id',
    'procedure_name',
    'procedure_code_std',
    'anesthesia_type',
    'operative_note',
    'findings',
    'complications',
    'post_op_instructions',
    'performed_at',
    'status',
    'visibility',
    'author_user_id',
    'author_role_slug',
    'signed_at',
    'signed_by_user_id',
    'signature_hash',
])]
class ClinicalProcedure extends Model
{
    use ClinicallyImmutable;

    protected $table = 'clinical_procedures';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'hospital_admission_id' => 'integer',
            'medical_specialty_id' => 'integer',
            'surgeon_doctor_id' => 'integer',
            'performed_at' => 'datetime',
            'status' => ClinicalRecordStatus::class,
            'visibility' => ClinicalVisibility::class,
            'author_user_id' => 'integer',
            'signed_by_user_id' => 'integer',
            'signed_at' => 'datetime',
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
     * @return BelongsTo<HospitalAdmission, $this>
     */
    public function hospitalAdmission(): BelongsTo
    {
        return $this->belongsTo(HospitalAdmission::class);
    }

    /**
     * @return BelongsTo<Doctor, $this>
     */
    public function surgeonDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'surgeon_doctor_id');
    }

    /**
     * @return BelongsTo<MedicalSpecialty, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(MedicalSpecialty::class, 'medical_specialty_id');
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
