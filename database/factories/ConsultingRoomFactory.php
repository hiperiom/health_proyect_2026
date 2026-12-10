<?php

namespace Database\Factories;

use App\Models\ConsultingRoom;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsultingRoom>
 */
class ConsultingRoomFactory extends Factory
{
    protected $model = ConsultingRoom::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(400, 999);

        return [
            'code' => "CON-{$number}",
            'name' => "Consultorio {$number}",
            'floor' => fake()->randomElement(['Planta Baja', 'Piso 1', 'Piso 2', 'Piso 3']),
            'wing' => fake()->randomElement(['Ala Norte', 'Ala Sur', 'Torre Clínica']),
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
