<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AppointmentBooking extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'appointment_bookings';

    protected $fillable = [
        'code',
        'patient_user_id',
        'outpatient_center',
        'outpatient_location',
        'medical_specialty_id',
        'specialty_name',
        'doctor_id',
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
}
