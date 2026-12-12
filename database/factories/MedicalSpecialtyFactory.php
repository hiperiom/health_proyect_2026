<?php

namespace Database\Factories;

use App\Models\MedicalSpecialty;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalSpecialty>
 */
class MedicalSpecialtyFactory extends Factory
{
    protected $model = MedicalSpecialty::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true),
            'description' => $this->faker->sentence(12),
            'image' => null,
            'parent_id' => null,
            'is_active' => true,
        ];
    }

    public function withParent(MedicalSpecialty $parent): static
    {
        return $this->state(fn (): array => [
            'parent_id' => $parent->id,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
