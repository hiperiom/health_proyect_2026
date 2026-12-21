<?php

namespace Database\Factories;

use App\Enums\FacilitySpaceType;
use App\Enums\SpaceOperationalStatus;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FacilitySpace>
 */
class FacilitySpaceFactory extends Factory
{
    protected $model = FacilitySpace::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = strtoupper($this->faker->unique()->bothify('###?'));

        return [
            'uuid' => (string) Str::uuid(),
            'branch_floor_id' => BranchFloor::factory(),
            'space_type' => FacilitySpaceType::Office,
            'code' => "ESP-{$suffix}",
            'name' => "Espacio {$suffix}",
            'wing' => null,
            'operational_status' => SpaceOperationalStatus::Available,
            'capacity' => 1,
            'is_bookable' => true,
            'attributes' => [
                'specialty_focus' => null,
                'workstation_count' => 1,
                'has_exam_table' => true,
                'has_sink' => true,
                'has_computer' => true,
                'has_printer' => false,
                'has_telemedicine_kit' => false,
            ],
            'notes' => null,
            'is_active' => true,
            'legacy_hospital_room_id' => null,
            'legacy_consulting_room_id' => null,
        ];
    }

    public function room(): static
    {
        return $this->state(fn (): array => [
            'space_type' => FacilitySpaceType::Room,
            'code' => 'HAB-'.$this->faker->unique()->numerify('###'),
            'name' => 'Habitación '.$this->faker->numerify('###'),
            'capacity' => 1,
            'is_bookable' => false,
            'attributes' => [
                'room_type' => 'individual',
                'bed_capacity' => 1,
                'gender_policy' => 'any',
                'isolation_type' => 'none',
                'has_oxygen' => true,
                'has_suction' => false,
                'has_monitor' => false,
                'has_private_bathroom' => true,
                'has_companion_bed' => true,
                'has_nurse_call' => true,
                'has_air_conditioning' => true,
                'daily_rate' => 150.0,
            ],
        ]);
    }

    public function office(): static
    {
        return $this->state(fn (): array => [
            'space_type' => FacilitySpaceType::Office,
            'code' => 'CON-'.$this->faker->unique()->numerify('###'),
            'name' => 'Consultorio '.$this->faker->numerify('###'),
            'capacity' => 1,
            'is_bookable' => true,
            'attributes' => [
                'specialty_focus' => 'Medicina Interna',
                'workstation_count' => 1,
                'has_exam_table' => true,
                'has_sink' => true,
                'has_computer' => true,
                'has_printer' => false,
                'has_telemedicine_kit' => false,
            ],
        ]);
    }

    public function operatingRoom(): static
    {
        return $this->state(fn (): array => [
            'space_type' => FacilitySpaceType::OperatingRoom,
            'code' => 'QRX-'.$this->faker->unique()->numerify('###'),
            'name' => 'Quirófano '.$this->faker->numerify('###'),
            'capacity' => 1,
            'is_bookable' => false,
            'attributes' => [
                'surgery_complexity' => 'general',
                'sterilization_status' => 'sterile',
                'last_sterilized_at' => now()->toIso8601String(),
                'has_anesthesia_machine' => true,
                'has_laminar_flow' => true,
                'has_c_arm' => false,
                'has_defibrillator' => true,
                'has_laparoscopy_tower' => false,
                'has_oxygen' => true,
                'has_suction' => true,
            ],
        ]);
    }

    public function cubicle(): static
    {
        return $this->state(fn (): array => [
            'space_type' => FacilitySpaceType::Cubicle,
            'code' => 'CUB-'.$this->faker->unique()->numerify('###'),
            'name' => 'Cubículo '.$this->faker->numerify('###'),
            'capacity' => 1,
            'is_bookable' => true,
            'attributes' => [
                'cubicle_purpose' => 'triage',
                'cleaning_status' => 'clean',
                'has_curtain_or_partition' => true,
                'has_oxygen' => false,
                'has_monitor' => true,
                'has_stretcher_or_chair' => true,
            ],
        ]);
    }

    public function laboratory(): static
    {
        return $this->state(fn (): array => [
            'space_type' => FacilitySpaceType::Laboratory,
            'code' => 'LAB-'.$this->faker->unique()->numerify('###'),
            'name' => 'Laboratorio '.$this->faker->numerify('###'),
            'capacity' => 2,
            'is_bookable' => true,
            'attributes' => [
                'lab_category' => 'clinical',
                'biosafety_level' => 'bsl2',
                'sterilization_status' => 'sterile',
                'workstation_count' => 2,
                'has_centrifuge' => true,
                'has_biosafety_cabinet' => true,
                'has_cold_storage' => true,
                'has_sample_reception' => true,
                'has_sink' => true,
            ],
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
