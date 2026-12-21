<?php

namespace App\Models;

use App\Enums\AppointmentModality;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotVisibility;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'health_center_id',
    'ambulatory_id',
    'medical_specialty_id',
    'doctor_id',
    'consulting_room_id',
    'facility_space_id',
    'consulting_room',
    'period_type',
    'start_date',
    'end_date',
    'shift_preset',
    'start_time',
    'end_time',
    'break_start_time',
    'break_end_time',
    'patients_per_hour',
    'visibility',
    'appointment_modality',
    'modality_distribution',
    'work_days',
    'is_active',
    'notes',
    'created_by_user_id',
])]
class AppointmentSchedule extends Model
{
    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_type' => SchedulePeriod::class,
            'shift_preset' => ScheduleShiftPreset::class,
            'visibility' => SlotVisibility::class,
            'appointment_modality' => AppointmentModality::class,
            'modality_distribution' => 'array',
            'start_date' => 'date',
            'end_date' => 'date',
            'patients_per_hour' => 'integer',
            'work_days' => 'array',
            'is_active' => 'boolean',
        ];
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

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<AppointmentSlot, $this> */
    public function slots(): HasMany
    {
        return $this->hasMany(AppointmentSlot::class);
    }
}
