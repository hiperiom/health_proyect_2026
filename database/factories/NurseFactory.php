<?php

namespace Database\Factories;

use App\Enums\NursingArea;
use App\Enums\NursingLevel;
use App\Enums\WorkShift;
use App\Models\Nurse;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Nurse>
 */
class NurseFactory extends Factory
{
    protected $model = Nurse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'license_number' => 'CEV-'.$this->faker->unique()->numerify('#####'),
            'nursing_level' => $this->faker->randomElement(NursingLevel::cases()),
            'service_area' => $this->faker->randomElement(NursingArea::cases()),
            'shift' => $this->faker->randomElement(WorkShift::cases()),
            'hire_date' => $this->faker->date('Y-m-d', 'now'),
            'has_bls_certification' => $this->faker->boolean(60),
            'emergency_contact_name' => $this->faker->name(),
            'emergency_contact_phone' => '0414'.$this->faker->numerify('#######'),
            'shift_notes' => null,
            'is_active' => true,
            'created_by_user_id' => null,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
