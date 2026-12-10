<?php

namespace Database\Factories;

use App\Models\TelemedicineSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TelemedicineSession>
 */
class TelemedicineSessionFactory extends Factory
{
    protected $model = TelemedicineSession::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $suffix = Str::upper(Str::random(5));

        return [
            'code' => 'TLM-'.now()->format('Y').'-'.$suffix,
            'openvidu_session_id' => 'medicalapp_tlm_'.Str::lower($suffix),
            'doctor_user_id' => User::factory(),
            'patient_user_id' => User::factory(),
            'specialty_name' => 'Medicina Interna',
            'reason' => 'Control médico general por videoconsulta',
            'status' => 'active',
            'scheduled_at' => now(),
            'started_at' => now(),
            'ended_at' => null,
            'clinical_notes' => '',
            'vitals_snapshot' => [
                'bp' => '124/80 mmHg',
                'hr' => '74 lpm',
                'rr' => '16 rpm',
                'spo2' => '98%',
                'temp' => '36.6 °C',
                'weight' => '70.0 kg',
                'recorded_at' => 'Hoy, 09:00 AM',
            ],
            'medical_history_snapshot' => [
                'allergies' => ['Penicilina'],
                'chronic_conditions' => ['Hipertensión arterial'],
                'surgical_history' => ['Ninguna'],
                'daily_medications' => ['Losartán 50 mg VO diario'],
                'blood_type' => 'O+',
                'prior_visits' => [],
            ],
            'prescriptions' => [],
            'lab_orders' => [],
            'certificates' => [],
        ];
    }
}
