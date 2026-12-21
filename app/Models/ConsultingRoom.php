<?php

namespace App\Models;

use Database\Factories\ConsultingRoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'branch_floor_id',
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

    /** @return BelongsTo<BranchFloor, $this> */
    public function floorRecord(): BelongsTo
    {
        return $this->belongsTo(BranchFloor::class, 'branch_floor_id');
    }

    /** @return HasOne<FacilitySpace, $this> */
    public function facilitySpace(): HasOne
    {
        return $this->hasOne(FacilitySpace::class, 'legacy_consulting_room_id');
    }

    /**
     * Legacy-compatible scope: requires consulting room active and, when linked to a
     * branch floor, requires the entire floor/branch/health-center hierarchy to be active.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEffectivelyActive(Builder $query): Builder
    {
        return $query
            ->where('consulting_rooms.is_active', true)
            ->where(static function (Builder $inner): void {
                $inner->whereNull('consulting_rooms.branch_floor_id')
                    ->orWhereHas('floorRecord', static function (Builder $floorQuery): void {
                        $floorQuery->effectivelyActive();
                    });
            });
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
