<?php

namespace App\Models;

use App\Enums\HospitalFloor;
use App\Enums\HospitalRoomType;
use App\Enums\RoomGenderPolicy;
use App\Enums\RoomIsolationType;
use App\Enums\RoomOccupancyStatus;
use Database\Factories\HospitalRoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'branch_floor_id',
    'code',
    'name',
    'floor',
    'wing',
    'room_type',
    'bed_capacity',
    'gender_policy',
    'occupancy_status',
    'isolation_type',
    'has_oxygen',
    'has_suction',
    'has_monitor',
    'has_private_bathroom',
    'has_companion_bed',
    'has_nurse_call',
    'has_air_conditioning',
    'daily_rate',
    'notes',
    'is_active',
])]
class HospitalRoom extends Model
{
    /** @use HasFactory<HospitalRoomFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'floor' => HospitalFloor::class,
            'room_type' => HospitalRoomType::class,
            'bed_capacity' => 'integer',
            'gender_policy' => RoomGenderPolicy::class,
            'occupancy_status' => RoomOccupancyStatus::class,
            'isolation_type' => RoomIsolationType::class,
            'has_oxygen' => 'boolean',
            'has_suction' => 'boolean',
            'has_monitor' => 'boolean',
            'has_private_bathroom' => 'boolean',
            'has_companion_bed' => 'boolean',
            'has_nurse_call' => 'boolean',
            'has_air_conditioning' => 'boolean',
            'daily_rate' => 'decimal:2',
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
        return $this->hasOne(FacilitySpace::class, 'legacy_hospital_room_id');
    }
}
