<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property string $substance
 * @property string $category
 * @property string $criticality
 * @property string|null $reaction
 * @property string $clinical_status
 * @property int|null $recorded_by_user_id
 * @property string|null $recorded_by_role
 * @property Carbon|null $recorded_at
 */
#[Fillable([
    'medical_record_id',
    'clinical_episode_id',
    'substance',
    'category',
    'criticality',
    'reaction',
    'clinical_status',
    'recorded_by_user_id',
    'recorded_by_role',
    'recorded_at',
])]
class PatientAllergy extends Model
{
    protected $table = 'patient_allergies';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'recorded_by_user_id' => 'integer',
            'recorded_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
