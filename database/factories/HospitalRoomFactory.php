<?php

namespace Database\Factories;

use App\Enums\HospitalFloor;
use App\Enums\HospitalRoomType;
use App\Enums\RoomGenderPolicy;
use App\Enums\RoomIsolationType;
use App\Enums\RoomOccupancyStatus;
use App\Models\HospitalRoom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HospitalRoom>
 */
class HospitalRoomFactory extends Factory
{
    protected $model = HospitalRoom::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = $this->faker->unique()->numberBetween(500, 999);

        return [
            'code' => "HAB-{$number}",
            'name' => "Habitación {$number}",
            'floor' => HospitalFloor::Floor1,
            'wing' => 'Hospitalización General',
            'room_type' => HospitalRoomType::Individual,
            'bed_capacity' => 1,
            'gender_policy' => RoomGenderPolicy::Any,
            'occupancy_status' => RoomOccupancyStatus::Available,
            'isolation_type' => RoomIsolationType::None,
            'has_oxygen' => true,
            'has_suction' => false,
            'has_monitor' => false,
            'has_private_bathroom' => true,
            'has_companion_bed' => true,
            'has_nurse_call' => true,
            'has_air_conditioning' => true,
            'daily_rate' => 150.00,
            'notes' => null,
            'is_active' => true,
        ];
    }
}
