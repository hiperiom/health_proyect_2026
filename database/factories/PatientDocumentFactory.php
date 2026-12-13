<?php

namespace Database\Factories;

use App\Models\PatientDocument;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PatientDocument>
 */
class PatientDocumentFactory extends Factory
{
    protected $model = PatientDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $patient = User::factory();

        return [
            'patient_user_id' => $patient,
            'appointment_booking_id' => null,
            'uploaded_by_user_id' => $patient,
            'description' => fake()->sentence(4),
            'document_date' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'original_name' => 'informe-medico-'.fake()->numberBetween(100, 999).'.pdf',
            'stored_path' => 'patient-documents/1/'.Str::uuid()->toString().'.pdf',
            'disk' => 'local',
            'mime_type' => 'application/pdf',
            'size_bytes' => fake()->numberBetween(12_000, 2_500_000),
        ];
    }
}
