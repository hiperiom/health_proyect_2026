<?php

namespace App\Models;

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentFinalizationOutcome;
use App\Enums\AppointmentModality;
use Database\Factories\AppointmentBookingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property int $patient_user_id
 * @property int|null $medical_record_id
 * @property int|null $clinical_episode_id
 * @property int|null $booked_by_user_id
 * @property int|null $parent_booking_id
 * @property int|null $root_booking_id
 * @property int $sequence_number
 * @property int|null $health_center_id
 * @property int|null $ambulatory_id
 * @property string|null $outpatient_center
 * @property string|null $outpatient_location
 * @property int|null $medical_specialty_id
 * @property string|null $specialty_name
 * @property int|null $doctor_id
 * @property int|null $appointment_slot_id
 * @property AppointmentModality|null $appointment_modality
 * @property int|null $queue_number
 * @property int|null $arrival_order
 * @property string|null $arrival_order_slot_hour
 * @property string|null $doctor_name
 * @property string|null $doctor_specialty_label
 * @property Carbon|null $appointment_date
 * @property string|null $appointment_time
 * @property string|null $consultation_reason
 * @property array<int, mixed>|null $lab_exams
 * @property string $status
 * @property AppointmentFinalizationOutcome|null $finalization_outcome
 * @property string|null $referral_notes
 * @property Carbon|null $confirmed_at
 * @property int|null $confirmed_by_user_id
 * @property Carbon|null $checked_in_at
 * @property int|null $checked_in_by_user_id
 * @property Carbon|null $called_at
 * @property int|null $called_by_user_id
 * @property int $call_count
 * @property Carbon|null $deferred_at
 * @property int|null $deferred_by_user_id
 * @property int $deferred_count
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by_user_id
 * @property string|null $cancellation_reason
 * @property Carbon|null $expired_at
 * @property Carbon|null $rescheduled_at
 * @property int|null $rescheduled_by_user_id
 * @property Carbon|null $reminder_48h_sent_at
 * @property Carbon|null $reminder_24h_sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User|null $patient
 * @property-read User|null $bookedBy
 * @property-read self|null $parentBooking
 * @property-read self|null $rootBooking
 * @property-read HealthCenter|null $healthCenter
 * @property-read Ambulatory|null $ambulatory
 * @property-read AppointmentSlot|null $appointmentSlot
 * @property-read MedicalSpecialty|null $specialty
 * @property-read Doctor|null $doctor
 */
#[Fillable([
    'code',
    'patient_user_id',
    'medical_record_id',
    'clinical_episode_id',
    'booked_by_user_id',
    'parent_booking_id',
    'root_booking_id',
    'sequence_number',
    'health_center_id',
    'ambulatory_id',
    'outpatient_center',
    'outpatient_location',
    'medical_specialty_id',
    'specialty_name',
    'doctor_id',
    'appointment_slot_id',
    'appointment_modality',
    'queue_number',
    'arrival_order',
    'arrival_order_slot_hour',
    'doctor_name',
    'doctor_specialty_label',
    'appointment_date',
    'appointment_time',
    'consultation_reason',
    'lab_exams',
    'status',
    'finalization_outcome',
    'referral_notes',
    'confirmed_at',
    'confirmed_by_user_id',
    'checked_in_at',
    'checked_in_by_user_id',
    'called_at',
    'called_by_user_id',
    'call_count',
    'deferred_at',
    'deferred_by_user_id',
    'deferred_count',
    'cancelled_at',
    'cancelled_by_user_id',
    'cancellation_reason',
    'expired_at',
    'rescheduled_at',
    'rescheduled_by_user_id',
    'reminder_48h_sent_at',
    'reminder_24h_sent_at',
])]
class AppointmentBooking extends Model
{
    /** @use HasFactory<AppointmentBookingFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'appointment_bookings';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'patient_user_id' => 'integer',
            'medical_record_id' => 'integer',
            'clinical_episode_id' => 'integer',
            'booked_by_user_id' => 'integer',
            'parent_booking_id' => 'integer',
            'root_booking_id' => 'integer',
            'sequence_number' => 'integer',
            'appointment_date' => 'date',
            'appointment_modality' => AppointmentModality::class,
            'finalization_outcome' => AppointmentFinalizationOutcome::class,
            'queue_number' => 'integer',
            'arrival_order' => 'integer',
            'lab_exams' => 'array',
            'confirmed_at' => 'datetime',
            'confirmed_by_user_id' => 'integer',
            'checked_in_at' => 'datetime',
            'checked_in_by_user_id' => 'integer',
            'called_at' => 'datetime',
            'called_by_user_id' => 'integer',
            'call_count' => 'integer',
            'deferred_at' => 'datetime',
            'deferred_by_user_id' => 'integer',
            'deferred_count' => 'integer',
            'cancelled_at' => 'datetime',
            'cancelled_by_user_id' => 'integer',
            'expired_at' => 'datetime',
            'rescheduled_at' => 'datetime',
            'rescheduled_by_user_id' => 'integer',
            'reminder_48h_sent_at' => 'datetime',
            'reminder_24h_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $booking): void {
            $booking->arrival_order_slot_hour = self::extractSlotHour($booking->appointment_time);
        });
    }

    public static function extractSlotHour(?string $appointmentTime): ?string
    {
        if ($appointmentTime === null) {
            return null;
        }

        $trimmed = trim($appointmentTime);

        if ($trimmed === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):\d{2}/', $trimmed, $matches) === 1) {
            $hour = (int) $matches[1];

            if ($hour >= 0 && $hour <= 23) {
                return str_pad((string) $hour, 2, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    public function statusEnum(): AppointmentBookingStatus
    {
        return AppointmentBookingStatus::resolve((string) $this->status);
    }

    public function isVideoRoomJoinable(): bool
    {
        if ($this->appointment_modality !== AppointmentModality::Video) {
            return false;
        }

        return in_array($this->statusEnum(), [
            AppointmentBookingStatus::Confirmed,
            AppointmentBookingStatus::WaitingAttention,
            AppointmentBookingStatus::Preconsultation,
            AppointmentBookingStatus::ReadyForConsultation,
            AppointmentBookingStatus::InConsultation,
        ], true);
    }

    /**
     * @return HasOne<TelemedicineSession, $this>
     */
    public function telemedicineSession(): HasOne
    {
        return $this->hasOne(TelemedicineSession::class, 'appointment_booking_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'patient_user_id');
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
     * @return BelongsTo<User, $this>
     */
    public function bookedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by_user_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parentBooking(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_booking_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function rootBooking(): BelongsTo
    {
        return $this->belongsTo(self::class, 'root_booking_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function followUpBookings(): HasMany
    {
        return $this->hasMany(self::class, 'parent_booking_id');
    }

    /**
     * @return HasMany<AppointmentBookingStatusHistory, $this>
     */
    public function statusHistories(): HasMany
    {
        return $this->hasMany(AppointmentBookingStatusHistory::class, 'appointment_booking_id')->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function checkedInBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_in_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function calledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'called_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deferred_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rescheduledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rescheduled_by_user_id');
    }

    /**
     * @return BelongsTo<HealthCenter, $this>
     */
    public function healthCenter(): BelongsTo
    {
        return $this->belongsTo(HealthCenter::class, 'health_center_id');
    }

    /**
     * @return BelongsTo<Ambulatory, $this>
     */
    public function ambulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class, 'ambulatory_id');
    }

    /**
     * @return BelongsTo<AppointmentSlot, $this>
     */
    public function appointmentSlot(): BelongsTo
    {
        return $this->belongsTo(AppointmentSlot::class, 'appointment_slot_id');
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
        return $this->belongsTo(Doctor::class, 'doctor_id');
    }

    /**
     * @return HasMany<PatientDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'appointment_booking_id');
    }

    /**
     * @return BelongsToMany<PatientDocument, $this>
     */
    public function attachedDocuments(): BelongsToMany
    {
        return $this->belongsToMany(
            PatientDocument::class,
            'appointment_booking_patient_document',
            'appointment_booking_id',
            'patient_document_id',
        )->withTimestamps();
    }
}
