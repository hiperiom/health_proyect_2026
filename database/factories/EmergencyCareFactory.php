<?php

namespace Database\Factories;

use App\Enums\EmergencyCareStatus;
use App\Enums\EmergencyEventType;
use App\Enums\EmergencyTriageLevel;
use App\Models\EmergencyCare;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EmergencyCare>
 */
class EmergencyCareFactory extends Factory
{
    protected $model = EmergencyCare::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_code' => 'EMG-'.now()->format('Ymd').'-'.strtoupper(Str::random(4)),
            'patient_user_id' => User::factory()->paciente(),
            'is_unidentified' => false,
            'unidentified_alias' => null,
            'unidentified_notes' => null,
            'medical_record_id' => null,
            'clinical_episode_id' => null,
            'health_center_id' => null,
            'ambulatory_id' => null,
            'event_type' => fake()->randomElement(EmergencyEventType::cases()),
            'triage_level' => fake()->randomElement([
                EmergencyTriageLevel::Level1,
                EmergencyTriageLevel::Level2,
                EmergencyTriageLevel::Level3,
            ]),
            'status' => EmergencyCareStatus::InAttention,
            'arrived_at' => now(),
            'discharged_at' => null,
            'incident_location' => fake()->streetAddress(),
            'chief_complaint' => fake()->sentence(8),
            'initial_vitals' => [
                'blood_pressure' => '120/80',
                'heart_rate' => 88,
                'respiratory_rate' => 18,
                'temperature' => 36.7,
                'spo2' => 97,
            ],
            'procedures_applied' => 'Evaluación primaria ABCDE y estabilización inicial.',
            'clinical_notes' => null,
            'outcome_notes' => null,
            'registered_by_user_id' => null,
        ];
    }

    public function unidentified(): static
    {
        return $this->state(fn (): array => [
            'patient_user_id' => null,
            'is_unidentified' => true,
            'unidentified_alias' => 'NN Masculino - Accidente vial',
            'unidentified_notes' => 'Paciente masculino aprox. 30 años, ingresa sin documentos.',
        ]);
    }
}
