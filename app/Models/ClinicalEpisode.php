<?php

namespace App\Models;

use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Models\Concerns\ClinicallyImmutable;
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
 * @property int $medical_record_id
 * @property int|null $appointment_booking_id
 * @property string $episode_code
 * @property ClinicalEpisodeType $episode_type
 * @property string|null $modality
 * @property ClinicalEpisodeStatus $status
 * @property string $encounter_status
 * @property string|null $triage_level
 * @property int|null $ambulatory_id
 * @property int|null $medical_specialty_id
 * @property int|null $attending_doctor_id
 * @property string $chief_complaint
 * @property string $coding_system
 * @property string|null $primary_diagnosis_code
 * @property string|null $primary_diagnosis_name
 * @property string|null $discharge_summary
 * @property int|null $opened_by_user_id
 * @property Carbon|null $opened_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $signed_at
 * @property int|null $signed_by_user_id
 * @property string|null $signature_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read MedicalRecord $medicalRecord
 * @property-read Ambulatory|null $ambulatory
 * @property-read MedicalSpecialty|null $specialty
 * @property-read Doctor|null $attendingDoctor
 * @property-read User|null $openedBy
 * @property-read Collection<int, ClinicalActivity> $activities
 */
#[Fillable([
    'medical_record_id',
    'appointment_booking_id',
    'episode_code',
    'episode_type',
    'modality',
    'status',
    'encounter_status',
    'triage_level',
    'ambulatory_id',
    'medical_specialty_id',
    'attending_doctor_id',
    'chief_complaint',
    'coding_system',
    'primary_diagnosis_code',
    'primary_diagnosis_name',
    'discharge_summary',
    'opened_by_user_id',
    'opened_at',
    'closed_at',
    'signed_at',
    'signed_by_user_id',
    'signature_hash',
])]
class ClinicalEpisode extends Model
{
    use ClinicallyImmutable, HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'appointment_booking_id' => 'integer',
            'ambulatory_id' => 'integer',
            'medical_specialty_id' => 'integer',
            'attending_doctor_id' => 'integer',
            'opened_by_user_id' => 'integer',
            'signed_by_user_id' => 'integer',
            'episode_type' => ClinicalEpisodeType::class,
            'status' => ClinicalEpisodeStatus::class,
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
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
     * @return BelongsTo<Ambulatory, $this>
     */
    public function ambulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class);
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
    public function attendingDoctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class, 'attending_doctor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by_user_id');
    }

    /**
     * @return BelongsTo<AppointmentBooking, $this>
     */
    public function appointmentBooking(): BelongsTo
    {
        return $this->belongsTo(AppointmentBooking::class, 'appointment_booking_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }

    /**
     * @return HasMany<ClinicalActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(ClinicalActivity::class)->latest('occurred_at');
    }
}
