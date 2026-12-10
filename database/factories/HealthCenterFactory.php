<?php

namespace Database\Factories;

use App\Models\HealthCenter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HealthCenter>
 */
class HealthCenterFactory extends Factory
{
    protected $model = HealthCenter::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Centro de Salud '.fake()->unique()->company(),
            'center_type' => fake()->randomElement(array_keys(HealthCenter::CENTER_TYPES)),
            'tax_id' => 'J-'.fake()->numerify('########-#'),
            'phone' => '+58 212-'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
            'description' => fake()->sentence(12),
            'google_maps_url' => 'https://www.google.com/maps?q=10.4959,-66.8537',
            'image' => null,
            'is_active' => true,
        ];
    }
}
