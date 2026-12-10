<?php

namespace App\Models;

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
    use HasFactory, SoftDeletes;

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
}
