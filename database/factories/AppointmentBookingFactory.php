<?php

namespace Database\Factories;

use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AppointmentBooking>
 */
class AppointmentBookingFactory extends Factory
{
    protected $model = AppointmentBooking::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'CIT-'.now()->format('Y').'-'.strtoupper(fake()->unique()->bothify('####')),
            'patient_user_id' => User::factory(),
            'outpatient_center' => 'Centro Norte',
            'outpatient_location' => 'Av. Principal',
            'medical_specialty_id' => null,
            'specialty_name' => 'Cardiología',
            'doctor_id' => null,
            'doctor_name' => 'Dra. Elena R.',
            'doctor_specialty_label' => 'Cardióloga',
            'appointment_date' => now()->addDays(2)->toDateString(),
            'appointment_time' => '09:30',
            'consultation_reason' => 'Control de presión arterial',
            'lab_exams' => [],
            'status' => 'confirmed',
        ];
    }

    public function pendingConfirmation(): static
    {
        return $this->state(fn (): array => [
            'status' => 'pending_confirmation',
        ]);
    }

    public function checkedIn(?int $byUserId = null): static
    {
        return $this->state(fn (): array => [
            'status' => 'waiting_attention',
            'checked_in_at' => now(),
            'checked_in_by_user_id' => $byUserId,
        ]);
    }
}
