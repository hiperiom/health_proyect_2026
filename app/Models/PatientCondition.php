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
 * @property string $coding_system
 * @property string|null $code
 * @property string $display_name
 * @property string $category
 * @property string|null $severity
 * @property string $clinical_status
 * @property bool $is_pinned_alert
 * @property Carbon|null $onset_date
 * @property string|null $notes
 * @property int|null $recorded_by_user_id
 * @property string|null $recorded_by_role
 */
#[Fillable([
    'medical_record_id',
    'clinical_episode_id',
    'coding_system',
    'code',
    'display_name',
    'category',
    'severity',
    'clinical_status',
    'is_pinned_alert',
    'onset_date',
    'notes',
    'recorded_by_user_id',
    'recorded_by_role',
])]
class PatientCondition extends Model
{
    protected $table = 'patient_conditions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'is_pinned_alert' => 'boolean',
            'onset_date' => 'date',
            'recorded_by_user_id' => 'integer',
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
