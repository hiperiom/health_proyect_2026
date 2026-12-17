<?php

namespace Database\Factories;

use App\Enums\AppointmentModality;
use App\Models\PatientPromotion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PatientPromotion>
 */
class PatientPromotionFactory extends Factory
{
    protected $model = PatientPromotion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(3),
            'description' => $this->faker->sentence(8),
            'badge_label' => '20% DCTO',
            'icon' => $this->faker->randomElement(PatientPromotion::ALLOWED_ICONS),
            'cta_label' => 'Aprovechar oferta',
            'cta_variant' => 'primary',
            'appointment_modality' => $this->faker->randomElement(AppointmentModality::values()),
            'terms' => $this->faker->sentence(12),
            'starts_at' => null,
            'ends_at' => null,
            'display_order' => 1,
            'is_featured' => false,
            'is_active' => true,
            'created_by_user_id' => null,
        ];
    }

    public function featured(): static
    {
        return $this->state(fn (): array => [
            'is_featured' => true,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subDays(30)->toDateString(),
            'ends_at' => now()->subDay()->toDateString(),
        ]);
    }
}
