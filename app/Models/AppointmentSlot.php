<?php

namespace App\Models;

use App\Enums\AppointmentModality;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $appointment_schedule_id
 * @property int $health_center_id
 * @property int $ambulatory_id
 * @property int $medical_specialty_id
 * @property int $doctor_id
 * @property int|null $consulting_room_id
 * @property int|null $facility_space_id
 * @property string|null $consulting_room
 * @property Carbon $slot_date
 * @property string $start_time
 * @property string $end_time
 * @property SlotType $slot_type
 * @property AppointmentModality|null $appointment_modality
 * @property int|null $queue_number
 * @property SlotVisibility $visibility
 * @property int $capacity
 * @property SlotStatus $status
 * @property string|null $patient_name
 * @property string|null $notes
 * @property-read AppointmentSchedule|null $schedule
 */
#[Fillable([
    'appointment_schedule_id',
    'health_center_id',
    'ambulatory_id',
    'medical_specialty_id',
    'doctor_id',
    'consulting_room_id',
    'facility_space_id',
    'consulting_room',
    'slot_date',
    'start_time',
    'end_time',
    'slot_type',
    'appointment_modality',
    'queue_number',
    'visibility',
    'capacity',
    'status',
    'patient_name',
    'notes',
])]
class AppointmentSlot extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'slot_date' => 'date',
            'slot_type' => SlotType::class,
            'appointment_modality' => AppointmentModality::class,
            'queue_number' => 'integer',
            'visibility' => SlotVisibility::class,
            'status' => SlotStatus::class,
            'capacity' => 'integer',
        ];
    }

    /** @return BelongsTo<AppointmentSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(AppointmentSchedule::class, 'appointment_schedule_id');
    }

    /** @return BelongsTo<HealthCenter, $this> */
    public function healthCenter(): BelongsTo
    {
        return $this->belongsTo(HealthCenter::class);
    }

    /** @return BelongsTo<Ambulatory, $this> */
    public function ambulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class);
    }

    /** @return BelongsTo<MedicalSpecialty, $this> */
    public function medicalSpecialty(): BelongsTo
    {
        return $this->belongsTo(MedicalSpecialty::class);
    }

    /** @return BelongsTo<Doctor, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /** @return BelongsTo<ConsultingRoom, $this> */
    public function consultingRoom(): BelongsTo
    {
        return $this->belongsTo(ConsultingRoom::class);
    }

    /** @return BelongsTo<FacilitySpace, $this> */
    public function facilitySpace(): BelongsTo
    {
        return $this->belongsTo(FacilitySpace::class);
    }
}
