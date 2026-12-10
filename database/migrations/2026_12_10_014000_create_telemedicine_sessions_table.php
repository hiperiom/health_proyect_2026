<?php

use App\Enums\ModuleType;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telemedicine_sessions')) {
            Schema::create('telemedicine_sessions', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 40)->unique();
                $table->string('openvidu_session_id', 120)->unique();
                $table->foreignId('doctor_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('patient_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('specialty_name', 120)->default('Medicina Interna');
                $table->string('reason', 255);
                $table->string('status', 30)->default('active')->index();
                $table->timestamp('scheduled_at')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->text('clinical_notes')->nullable();
                $table->json('vitals_snapshot')->nullable();
                $table->json('medical_history_snapshot')->nullable();
                $table->json('prescriptions')->nullable();
                $table->json('lab_orders')->nullable();
                $table->json('certificates')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        $now = now();

        $module = DB::table('modules')->where('name', 'telemedicine')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'telemedicine',
                'display_name' => 'Telemedicina',
                'type' => ModuleType::Registration->value,
                'description' => 'Videoconsulta clínica integrada con OpenVidu y panel lateral en tiempo real para historia médica, récipes, laboratorio y constancias.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Telemedicina',
                'type' => ModuleType::Registration->value,
                'description' => 'Videoconsulta clínica integrada con OpenVidu y panel lateral en tiempo real para historia médica, récipes, laboratorio y constancias.',
                'updated_at' => $now,
            ]);
        }

        $permissionsToRegister = [
            [
                'name' => 'View',
                'slug' => 'telemedicine.read',
                'module' => 'telemedicine',
                'description' => 'View and join assigned Telemedicina video consultations',
            ],
            [
                'name' => 'Create',
                'slug' => 'telemedicine.create',
                'module' => 'telemedicine',
                'description' => 'Record clinical evolution notes, prescriptions, lab orders, and medical certificates during Telemedicina consultations',
            ],
        ];

        $permissionIds = [];
        foreach ($permissionsToRegister as $permData) {
            $existing = DB::table('permissions')->where('slug', $permData['slug'])->first();
            if ($existing === null) {
                $permissionIds[$permData['slug']] = DB::table('permissions')->insertGetId([
                    ...$permData,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $permissionIds[$permData['slug']] = $existing->id;
            }
        }

        $rolePermissionsMap = [
            Role::SUPERUSER_SLUG => ['telemedicine.read', 'telemedicine.create'],
            'administrador' => ['telemedicine.read', 'telemedicine.create'],
            'doctor' => ['telemedicine.read', 'telemedicine.create'],
            'paciente' => ['telemedicine.read'],
        ];

        $roles = DB::table('roles')
            ->whereIn('slug', array_keys($rolePermissionsMap))
            ->get(['id', 'slug']);

        foreach ($roles as $role) {
            if (! DB::table('roles_modules')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($rolePermissionsMap[$role->slug] ?? [] as $slug) {
                $permId = $permissionIds[$slug] ?? null;
                if ($permId !== null && ! DB::table('roles_modules_permissions')
                    ->where('role_id', $role->id)
                    ->where('module_id', $moduleId)
                    ->where('permission_id', $permId)
                    ->exists()) {
                    DB::table('roles_modules_permissions')->insert([
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'permission_id' => $permId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // Seed initial telemedicine consultations when demo accounts exist
        $doctorUser = DB::table('users')->where('email', 'doctor@test.com')->first()
            ?? DB::table('users')->where('email', 'superusuario@test.com')->first();
        $patientUser = DB::table('users')->where('email', 'paciente@test.com')->first();

        if ($doctorUser !== null && $patientUser !== null && DB::table('telemedicine_sessions')->count() === 0) {
            DB::table('telemedicine_sessions')->insert([
                [
                    'code' => 'TLM-2026-001',
                    'openvidu_session_id' => 'medicalapp_tlm_2026_001',
                    'doctor_user_id' => $doctorUser->id,
                    'patient_user_id' => $patientUser->id,
                    'specialty_name' => 'Cardiología Clínica',
                    'reason' => 'Control de hipertensión arterial y revisión de perfil lipídico',
                    'status' => 'active',
                    'scheduled_at' => $now,
                    'started_at' => $now->copy()->subMinutes(6),
                    'ended_at' => null,
                    'clinical_notes' => 'Paciente femenino/masculino en seguimiento telemático. Refiere adecuada adherencia a Losartán 50 mg VO cada 12h sin cefalea ni disnea.',
                    'vitals_snapshot' => json_encode([
                        'bp' => '132/82 mmHg',
                        'hr' => '76 lpm',
                        'rr' => '16 rpm',
                        'spo2' => '98%',
                        'temp' => '36.6 °C',
                        'weight' => '74.5 kg',
                        'recorded_at' => 'Hoy, 10:15 AM',
                    ]),
                    'medical_history_snapshot' => json_encode([
                        'allergies' => ['Penicilina', 'Ibuprofeno'],
                        'chronic_conditions' => [
                            'Hipertensión arterial esencial (8 años)',
                            'Dislipidemia mixta controlada',
                        ],
                        'surgical_history' => ['Colecistectomía laparoscópica (2019)'],
                        'daily_medications' => [
                            'Losartán 50 mg VO cada 12 horas',
                            'Atorvastatina 20 mg VO en la noche',
                        ],
                        'blood_type' => 'O+',
                        'prior_visits' => [
                            [
                                'date' => '18 Nov 2026',
                                'title' => 'Control Cardiología',
                                'summary' => 'TA 128/80 mmHg. Se solicitó perfil lipídico y creatinina para control trimestral.',
                            ],
                            [
                                'date' => '04 Sep 2026',
                                'title' => 'Medicina Interna',
                                'summary' => 'Glicemia en ayunas 94 mg/dL, ECG ritmo sinusal normal.',
                            ],
                        ],
                    ]),
                    'prescriptions' => json_encode([
                        [
                            'id' => 'rx-seed-1',
                            'code' => 'RX-TLM-001',
                            'issued_at' => $now->copy()->subMinutes(2)->format('d/m/Y h:i A'),
                            'doctor_name' => $doctorUser->name,
                            'notes' => 'Mantener dieta baja en sodio y control de tensión arterial matutino.',
                            'items' => [
                                [
                                    'drug' => 'Losartán Potásico',
                                    'presentation' => 'Tabletas 50 mg',
                                    'dosage' => '1 tableta',
                                    'frequency' => 'Cada 12 horas',
                                    'duration' => '30 días',
                                    'instructions' => 'Tomar a las 8:00 AM y 8:00 PM con agua.',
                                ],
                            ],
                        ],
                    ]),
                    'lab_orders' => json_encode([]),
                    'certificates' => json_encode([]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        $module = DB::table('modules')->where('name', 'telemedicine')->first();
        $permissionIds = DB::table('permissions')
            ->where('module', 'telemedicine')
            ->pluck('id');

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        if ($permissionIds->isNotEmpty()) {
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }

        Schema::dropIfExists('telemedicine_sessions');
    }
};
