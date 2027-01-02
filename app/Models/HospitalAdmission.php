<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClinicalRecordStatus;
use App\Enums\ClinicalVisibility;
use App\Models\Concerns\ClinicallyImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $admission_code
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property int|null $ambulatory_id
 * @property int|null $attending_doctor_id
 * @property int|null $medical_specialty_id
 * @property string|null $ward_or_room
 * @property string $admission_type
 * @property string|null $admission_diagnosis_code
 * @property string $admission_diagnosis_name
 * @property string|null $discharge_diagnosis_code
 * @property string|null $discharge_diagnosis_name
 * @property string $coding_system
 * @property string|null $epicrisis
 * @property string|null $discharge_instructions
 * @property Carbon|null $admitted_at
 * @property Carbon|null $discharged_at
 * @property ClinicalRecordStatus $status
 * @property ClinicalVisibility $visibility
 * @property int|null $author_user_id
 * @property string|null $author_role_slug
 * @property Carbon|null $signed_at
 * @property int|null $signed_by_user_id
 * @property string|null $signature_hash
 */
#[Fillable([
    'admission_code',
    'medical_record_id',
    'clinical_episode_id',
    'ambulatory_id',
    'attending_doctor_id',
    'medical_specialty_id',
    'ward_or_room',
    'admission_type',
    'admission_diagnosis_code',
    'admission_diagnosis_name',
    'discharge_diagnosis_code',
    'discharge_diagnosis_name',
    'coding_system',
    'epicrisis',
    'discharge_instructions',
    'admitted_at',
    'discharged_at',
    'status',
    'visibility',
    'author_user_id',
    'author_role_slug',
    'signed_at',
    'signed_by_user_id',
    'signature_hash',
])]
class HospitalAdmission extends Model
{
    use ClinicallyImmutable;

    protected $table = 'hospital_admissions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'ambulatory_id' => 'integer',
            'attending_doctor_id' => 'integer',
            'medical_specialty_id' => 'integer',
            'admitted_at' => 'datetime',
            'discharged_at' => 'datetime',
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
     * @return BelongsTo<Doctor, $this>
     */
    public function attendingDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'attending_doctor_id');
    }

    /**
     * @return BelongsTo<MedicalSpecialty, $this>
     */
    public function specialty(): BelongsTo
    {
        return $this->belongsTo(MedicalSpecialty::class, 'medical_specialty_id');
    }

    /**
     * @return BelongsTo<Ambulatory, $this>
     */
    public function ambulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class);
    }

    /**
     * @return HasMany<ClinicalProcedure, $this>
     */
    public function procedures(): HasMany
    {
        return $this->hasMany(ClinicalProcedure::class);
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
