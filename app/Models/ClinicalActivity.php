<?php

namespace App\Models;

use App\Enums\ClinicalActivityType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $medical_record_id
 * @property int|null $clinical_episode_id
 * @property string $activity_code
 * @property ClinicalActivityType $activity_type
 * @property string $title
 * @property int|null $medical_specialty_id
 * @property int|null $doctor_id
 * @property int|null $ambulatory_id
 * @property int|null $appointment_booking_id
 * @property string|null $subjective
 * @property string|null $objective
 * @property string|null $assessment
 * @property string|null $plan
 * @property array<string, mixed>|null $vitals
 * @property string|null $diagnosis_code
 * @property string|null $diagnosis_name
 * @property string|null $lab_test_name
 * @property string|null $lab_result_summary
 * @property string|null $lab_reference_range
 * @property string|null $lab_flag
 * @property int|null $performed_by_user_id
 * @property Carbon|null $occurred_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read MedicalRecord $medicalRecord
 * @property-read ClinicalEpisode|null $episode
 * @property-read MedicalSpecialty|null $specialty
 * @property-read Doctor|null $doctor
 * @property-read Ambulatory|null $ambulatory
 * @property-read AppointmentBooking|null $appointmentBooking
 * @property-read User|null $performedBy
 */
#[Fillable([
    'medical_record_id',
    'clinical_episode_id',
    'activity_code',
    'activity_type',
    'title',
    'medical_specialty_id',
    'doctor_id',
    'ambulatory_id',
    'appointment_booking_id',
    'subjective',
    'objective',
    'assessment',
    'plan',
    'vitals',
    'diagnosis_code',
    'diagnosis_name',
    'lab_test_name',
    'lab_result_summary',
    'lab_reference_range',
    'lab_flag',
    'performed_by_user_id',
    'occurred_at',
])]
class ClinicalActivity extends Model
{
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'medical_specialty_id' => 'integer',
            'doctor_id' => 'integer',
            'ambulatory_id' => 'integer',
            'appointment_booking_id' => 'integer',
            'performed_by_user_id' => 'integer',
            'activity_type' => ClinicalActivityType::class,
            'vitals' => 'array',
            'occurred_at' => 'datetime',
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
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /**
     * @return BelongsTo<Ambulatory, $this>
     */
    public function ambulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class);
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
    public function performedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by_user_id');
    }
}
