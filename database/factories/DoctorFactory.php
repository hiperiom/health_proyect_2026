<?php

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    protected $model = Doctor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'license_number' => 'MPPS-'.$this->faker->unique()->numerify('######'),
            'hire_date' => $this->faker->date('Y-m-d', 'now'),
            'bio' => $this->faker->paragraph(2),
            'rating_average' => $this->faker->randomFloat(1, 4.2, 5.0),
            'rating_count' => $this->faker->numberBetween(8, 65),
            'signature_path' => null,
            'stamp_path' => null,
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
