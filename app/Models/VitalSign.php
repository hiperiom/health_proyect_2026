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
 * @property string $record_code
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property int|null $appointment_booking_id
 * @property float|null $weight_kg
 * @property float|null $height_cm
 * @property float|null $bmi
 * @property int|null $systolic_bp
 * @property int|null $diastolic_bp
 * @property int|null $heart_rate
 * @property int|null $respiratory_rate
 * @property float|null $temperature_c
 * @property int|null $spo2
 * @property float|null $glucose_mg_dl
 * @property int|null $pain_scale
 * @property string|null $triage_level
 * @property string|null $notes
 * @property ClinicalRecordStatus $status
 * @property ClinicalVisibility $visibility
 * @property int|null $author_user_id
 * @property string|null $author_role_slug
 * @property Carbon|null $signed_at
 * @property int|null $signed_by_user_id
 * @property string|null $signature_hash
 * @property Carbon|null $measured_at
 */
#[Fillable([
    'record_code',
    'medical_record_id',
    'clinical_episode_id',
    'appointment_booking_id',
    'weight_kg',
    'height_cm',
    'bmi',
    'systolic_bp',
    'diastolic_bp',
    'heart_rate',
    'respiratory_rate',
    'temperature_c',
    'spo2',
    'glucose_mg_dl',
    'pain_scale',
    'triage_level',
    'notes',
    'status',
    'visibility',
    'author_user_id',
    'author_role_slug',
    'signed_at',
    'signed_by_user_id',
    'signature_hash',
    'measured_at',
])]
class VitalSign extends Model
{
    use ClinicallyImmutable;

    protected $table = 'vital_signs';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'appointment_booking_id' => 'integer',
            'weight_kg' => 'float',
            'height_cm' => 'float',
            'bmi' => 'float',
            'systolic_bp' => 'integer',
            'diastolic_bp' => 'integer',
            'heart_rate' => 'integer',
            'respiratory_rate' => 'integer',
            'temperature_c' => 'float',
            'spo2' => 'integer',
            'glucose_mg_dl' => 'float',
            'pain_scale' => 'integer',
            'status' => ClinicalRecordStatus::class,
            'visibility' => ClinicalVisibility::class,
            'author_user_id' => 'integer',
            'signed_by_user_id' => 'integer',
            'signed_at' => 'datetime',
            'measured_at' => 'datetime',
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
     * @return BelongsTo<AppointmentBooking, $this>
     */
    public function appointmentBooking(): BelongsTo
    {
        return $this->belongsTo(AppointmentBooking::class);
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
