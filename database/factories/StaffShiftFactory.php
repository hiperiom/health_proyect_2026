<?php

namespace Database\Factories;

use App\Models\StaffShift;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffShift>
 */
class StaffShiftFactory extends Factory
{
    protected $model = StaffShift::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'GRD-'.now()->format('Y').'-'.strtoupper(fake()->unique()->bothify('###?')),
            'shift_date' => now()->toDateString(),
            'shift_type' => 'morning',
            'start_time' => '07:00',
            'end_time' => '15:00',
            'service_area' => 'Hospitalización Piso 2',
            'staff_user_id' => null,
            'staff_name' => 'Enf. '.fake()->name(),
            'staff_category' => 'nurse',
            'role_label' => 'Enfermera Especialista',
            'assigned_beds' => ['Cama 202', 'Cama 203'],
            'status' => 'active',
            'is_on_call' => false,
            'handover_notes' => null,
        ];
    }
}
