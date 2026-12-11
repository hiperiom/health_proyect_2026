<?php

namespace Database\Factories;

use App\Models\Doctor;
use App\Models\HomeCareConversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomeCareConversation>
 */
class HomeCareConversationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'patient_user_id' => User::factory(),
            'doctor_id' => Doctor::factory(),
            'activated_by_user_id' => User::factory(),
            'status' => HomeCareConversation::STATUS_ACTIVE,
            'activated_at' => now(),
        ];
    }
}
