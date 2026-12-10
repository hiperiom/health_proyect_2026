<?php

namespace Database\Factories;

use App\Models\MedicalRecord;
use App\Models\User;
use App\Support\MrnGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MedicalRecord>
 */
class MedicalRecordFactory extends Factory
{
    protected $model = MedicalRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'mrn' => MrnGenerator::format((int) now()->format('Y'), fake()->unique()->numberBetween(1000, 999999)),
            'fhir_uuid' => MrnGenerator::generateFhirUuid(),
            'patient_user_id' => User::factory(),
            'blood_type' => fake()->randomElement(['O+', 'O-', 'A+', 'A-', 'B+', 'AB+']),
            'allergies' => ['Penicilina'],
            'medical_history' => 'Hipertensión arterial esencial en control ambulatorio.',
            'surgical_history' => 'Apendicectomía (2018).',
            'family_history' => 'Diabetes mellitus tipo 2 en rama materna.',
            'chronic_medications' => ['Losartán 50 mg cada 24h'],
            'emergency_contact_name' => fake()->name(),
            'emergency_contact_phone' => '+58 414-'.fake()->numerify('#######'),
            'emergency_contact_relationship' => 'Familiar directo',
            'status' => 'active',
            'opened_at' => now(),
        ];
    }
}
