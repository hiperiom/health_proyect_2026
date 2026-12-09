<?php

namespace Database\Factories;

use App\Models\Municipality;
use App\Models\Parish;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Parish>
 */
class ParishFactory extends Factory
{
    protected $model = Parish::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->city(),
            'description' => $this->faker->sentence(10),
            'value' => strtoupper($this->faker->bothify('PR-###')),
            'municipality_id' => Municipality::factory(),
            'is_active' => true,
        ];
    }

    public function forMunicipality(Municipality $municipality): static
    {
        return $this->state(fn (): array => [
            'municipality_id' => $municipality->id,
        ]);
    }
}
