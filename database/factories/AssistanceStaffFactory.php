<?php

namespace Database\Factories;

use App\Enums\AssistanceArea;
use App\Enums\AssistancePosition;
use App\Enums\EmploymentType;
use App\Enums\WorkShift;
use App\Models\AssistanceStaff;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssistanceStaff>
 */
class AssistanceStaffFactory extends Factory
{
    protected $model = AssistanceStaff::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'employee_code' => 'PA-'.fake()->unique()->numerify('#####'),
            'position' => fake()->randomElement(AssistancePosition::cases())->value,
            'service_area' => fake()->randomElement(AssistanceArea::cases())->value,
            'shift' => fake()->randomElement(WorkShift::cases())->value,
            'employment_type' => fake()->randomElement(EmploymentType::cases())->value,
            'hire_date' => fake()->dateTimeBetween('-8 years', 'now')->format('Y-m-d'),
            'workstation' => 'Taquilla '.fake()->numberBetween(1, 6),
            'internal_extension' => 'Ext. '.fake()->numerify('###'),
            'supervisor_name' => fake()->name(),
            'has_biosecurity_training' => fake()->boolean(75),
            'emergency_contact_name' => fake()->name(),
            'emergency_contact_phone' => '0414'.fake()->numerify('#######'),
            'operational_notes' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
