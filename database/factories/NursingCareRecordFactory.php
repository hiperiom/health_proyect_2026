<?php

namespace Database\Factories;

use App\Models\NursingCareRecord;
use App\Models\StaffShift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NursingCareRecord>
 */
class NursingCareRecordFactory extends Factory
{
    protected $model = NursingCareRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'staff_shift_id' => StaffShift::factory(),
            'round_time' => '08:00',
            'patient_name' => fake()->name(),
            'bed_code' => 'Cama '.fake()->numberBetween(201, 230),
            'patient_initials' => 'PX',
            'acuity_level' => 'stable',
            'care_tasks' => [
                ['id' => 't-1', 'label' => 'Constantes vitales', 'completed' => false, 'completed_at' => null],
            ],
            'vitals' => [
                'bp' => '120/80',
                'hr' => 76,
                'temp' => 36.7,
                'spo2' => 98,
                'glucose' => 100,
                'ketones' => 'Neg',
                'insulin' => 'No aplica',
                'updated_at' => '08:00 AM',
            ],
            'medication_log' => [],
            'evolution_notes' => [],
            'is_critical' => false,
            'status' => 'in_progress',
        ];
    }
}
