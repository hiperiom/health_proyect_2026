<?php

namespace App\Models;

use App\Enums\AppointmentModality;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AppointmentBooking extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'appointment_bookings';

    protected $fillable = [
        'code',
        'patient_user_id',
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
        'doctor_name',
        'doctor_specialty_label',
        'appointment_date',
        'appointment_time',
        'consultation_reason',
        'lab_exams',
        'status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'appointment_date' => 'date',
            'appointment_modality' => AppointmentModality::class,
            'queue_number' => 'integer',
            'lab_exams' => 'array',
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
}
