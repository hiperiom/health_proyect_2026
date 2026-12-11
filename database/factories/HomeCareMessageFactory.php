<?php

namespace Database\Factories;

use App\Models\HomeCareConversation;
use App\Models\HomeCareMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomeCareMessage>
 */
class HomeCareMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'home_care_conversation_id' => HomeCareConversation::factory(),
            'sender_user_id' => User::factory(),
            'body' => fake()->sentence(),
        ];
    }
}
