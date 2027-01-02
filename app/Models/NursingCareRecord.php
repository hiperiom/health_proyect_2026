<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'staff_shift_id',
    'medical_record_id',
    'clinical_episode_id',
    'round_time',
    'patient_name',
    'bed_code',
    'patient_initials',
    'acuity_level',
    'care_tasks',
    'vitals',
    'medication_log',
    'evolution_notes',
    'is_critical',
    'status',
])]
class NursingCareRecord extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'nursing_care_records';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'staff_shift_id' => 'integer',
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'care_tasks' => 'array',
            'vitals' => 'array',
            'medication_log' => 'array',
            'evolution_notes' => 'array',
            'is_critical' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<MedicalRecord, $this>
     */
    public function medicalRecord(): BelongsTo
    {
        return $this->belongsTo(MedicalRecord::class, 'medical_record_id');
    }

    /**
     * @return BelongsTo<ClinicalEpisode, $this>
     */
    public function clinicalEpisode(): BelongsTo
    {
        return $this->belongsTo(ClinicalEpisode::class, 'clinical_episode_id');
    }

    /**
     * @return BelongsTo<StaffShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(StaffShift::class, 'staff_shift_id');
    }

    /**
     * @return HasMany<NursingAlert, $this>
     */
    public function alerts(): HasMany
    {
        return $this->hasMany(NursingAlert::class, 'nursing_care_record_id');
    }
}
