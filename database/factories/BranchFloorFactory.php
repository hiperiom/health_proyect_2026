<?php

namespace Database\Factories;

use App\Models\Ambulatory;
use App\Models\BranchFloor;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BranchFloor>
 */
class BranchFloorFactory extends Factory
{
    protected $model = BranchFloor::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $order = $this->faker->unique()->numberBetween(1, 30);

        return [
            'uuid' => (string) Str::uuid(),
            'ambulatory_id' => Ambulatory::factory(),
            'code' => "P{$order}",
            'name' => "Piso {$order}",
            'floor_order' => $order,
            'is_ground_floor' => false,
            'description' => null,
            'is_active' => true,
        ];
    }

    public function groundFloor(): static
    {
        return $this->state(fn (): array => [
            'code' => 'PB',
            'name' => 'Planta Baja',
            'floor_order' => 0,
            'is_ground_floor' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
