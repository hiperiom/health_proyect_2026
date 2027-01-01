<?php

namespace Database\Factories;

use App\Models\Ambulatory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ambulatory>
 */
class AmbulatoryFactory extends Factory
{
    protected $model = Ambulatory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $lat = $this->faker->latitude(10.45, 10.52);
        $lng = $this->faker->longitude(-66.95, -66.80);

        return [
            'name' => 'Ambulatorio '.$this->faker->unique()->city(),
            'description' => $this->faker->sentence(12),
            'google_maps_url' => "https://www.google.com/maps?q={$lat},{$lng}",
            'opening_time' => '07:00',
            'closing_time' => '18:00',
            'image' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
