<?php

namespace Database\Factories;

use App\Enums\NonWorkingDayType;
use App\Models\NonWorkingDay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NonWorkingDay>
 */
class NonWorkingDayFactory extends Factory
{
    protected $model = NonWorkingDay::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => now()->addDays(fake()->numberBetween(1, 90))->toDateString(),
            'title' => fake()->sentence(3),
            'type' => NonWorkingDayType::Holiday->value,
            'medical_specialty_id' => null,
            'doctor_id' => null,
            'is_recurring' => false,
            'notes' => null,
            'created_by_user_id' => null,
        ];
    }

    public function recurring(): static
    {
        return $this->state(fn (): array => [
            'is_recurring' => true,
        ]);
    }

    public function medicalVacation(): static
    {
        return $this->state(fn (): array => [
            'type' => NonWorkingDayType::MedicalVacation->value,
        ]);
    }

    public function administrativeBlock(): static
    {
        return $this->state(fn (): array => [
            'type' => NonWorkingDayType::AdministrativeBlock->value,
        ]);
    }
}
