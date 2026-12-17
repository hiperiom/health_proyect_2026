<?php

namespace App\Models;

use App\Enums\NonWorkingDayType;
use Database\Factories\NonWorkingDayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon|null $date
 * @property string $title
 * @property NonWorkingDayType $type
 * @property int|null $medical_specialty_id
 * @property int|null $doctor_id
 * @property bool $is_recurring
 * @property string|null $notes
 * @property int|null $created_by_user_id
 */
#[Fillable([
    'date',
    'title',
    'type',
    'medical_specialty_id',
    'doctor_id',
    'is_recurring',
    'notes',
    'created_by_user_id',
])]
class NonWorkingDay extends Model
{
    /** @use HasFactory<NonWorkingDayFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'type' => NonWorkingDayType::class,
            'is_recurring' => 'boolean',
        ];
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

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
