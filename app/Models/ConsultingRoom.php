<?php

namespace App\Models;

use Database\Factories\ConsultingRoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'name',
    'floor',
    'wing',
    'description',
    'is_active',
])]
class ConsultingRoom extends Model
{
    /** @use HasFactory<ConsultingRoomFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<AppointmentSchedule, $this> */
    public function schedules(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class);
    }

    /** @return HasMany<AppointmentSlot, $this> */
    public function slots(): HasMany
    {
        return $this->hasMany(AppointmentSlot::class);
    }
}
