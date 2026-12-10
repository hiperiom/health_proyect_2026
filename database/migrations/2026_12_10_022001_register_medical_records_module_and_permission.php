<?php

use App\Enums\ClinicalActivityType;
use App\Enums\ClinicalEpisodeStatus;
use App\Enums\ClinicalEpisodeType;
use App\Enums\ModuleType;
use App\Models\Role;
use App\Support\MrnGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $module = DB::table('modules')->where('name', 'medical-records')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'medical-records',
                'display_name' => 'Historias Médicas',
                'type' => ModuleType::Crud->value,
                'description' => 'Historia Clínica Electrónica (HCE) con identificador único MRN (Luhn + FHIR UUID), resumen IPS, episodios de emergencia y consulta con seguimiento, exámenes de laboratorio y derivación a citas con especialistas.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Historias Médicas',
                'type' => ModuleType::Crud->value,
                'description' => 'Historia Clínica Electrónica (HCE) con identificador único MRN (Luhn + FHIR UUID), resumen IPS, episodios de emergencia y consulta con seguimiento, exámenes de laboratorio y derivación a citas con especialistas.',
                'updated_at' => $now,
            ]);
        }

        $permissionsSpec = [
            ['name' => 'View',   'slug' => 'medical-records.read',   'description' => 'View electronic health records, episodes, and clinical activities'],
            ['name' => 'Create', 'slug' => 'medical-records.create', 'description' => 'Open new electronic health records, episodes, activities, and specialist referrals'],
            ['name' => 'Update', 'slug' => 'medical-records.update', 'description' => 'Update patient IPS summary and episode clinical statuses'],
            ['name' => 'Delete', 'slug' => 'medical-records.delete', 'description' => 'Archive or soft-delete electronic health records'],
        ];

        $permissionIds = [];

        foreach ($permissionsSpec as $spec) {
            $existing = DB::table('permissions')->where('slug', $spec['slug'])->first();

            if ($existing === null) {
                $permissionIds[] = DB::table('permissions')->insertGetId([
                    'name' => $spec['name'],
                    'slug' => $spec['slug'],
                    'module' => 'medical-records',
                    'description' => $spec['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $permissionIds[] = $existing->id;
            }
        }

        $targetSlugs = [Role::SUPERUSER_SLUG, 'administrador', 'doctor', 'enfermeria', 'asistencial'];
        $roles = DB::table('roles')->whereIn('slug', $targetSlugs)->get(['id']);

        foreach ($roles as $role) {
            if (! DB::table('roles_modules')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($permissionIds as $permissionId) {
                if (! DB::table('roles_modules_permissions')
                    ->where('role_id', $role->id)
                    ->where('module_id', $moduleId)
                    ->where('permission_id', $permissionId)
                    ->exists()) {
                    DB::table('roles_modules_permissions')->insert([
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // Seed 2 realistic Electronic Health Records if table is empty
        if (DB::table('medical_records')->count() === 0 && DB::table('users')->count() > 0) {
            $patientRoleId = DB::table('roles')->where('slug', 'paciente')->value('id');
            $openerId = DB::table('users')->orderBy('id')->value('id');
            $ambulatoryId = DB::table('ambulatories')->orderBy('id')->value('id');
            $specialtyId = DB::table('medical_specialties')->orderBy('id')->value('id');
            $specialtyName = DB::table('medical_specialties')->where('id', $specialtyId)->value('name') ?: 'Cardiología';
            $doctorRow = DB::table('doctors')->orderBy('id')->first();
            $doctorName = $doctorRow
                ? (DB::table('users')->where('id', $doctorRow->user_id)->value('name') ?: 'Dr. Alejandro Vargas')
                : 'Dr. Alejandro Vargas';

            // Patient 1: Ana Rita Chacón
            $patient1Id = DB::table('users')->where('email', 'ana.chacon@paciente.test')->value('id');
            if ($patient1Id === null) {
                $patient1Id = DB::table('users')->insertGetId([
                    'name' => 'Ana Rita Chacón',
                    'email' => 'ana.chacon@paciente.test',
                    'email_verified_at' => $now,
                    'password' => Hash::make('Paciente123!'),
                    'status' => 'active',
                    'active_role_id' => $patientRoleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                if ($patientRoleId) {
                    DB::table('users_roles')->insertOrIgnore([
                        'user_id' => $patient1Id,
                        'role_id' => $patientRoleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                DB::table('users_profiles')->insert([
                    'user_id' => $patient1Id,
                    'created_by_user_id' => $openerId,
                    'first_name' => 'Ana Rita',
                    'last_name' => 'Chacón de Aliano',
                    'nacionality' => 'V',
                    'dni' => '14700188',
                    'birth_date' => '1968-03-15',
                    'gender' => 'F',
                    'phone_mobile' => '+58 412-5483323',
                    'address' => 'Av. Francisco de Miranda, Chacao, Caracas',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $record1Id = DB::table('medical_records')->insertGetId([
                'mrn' => MrnGenerator::format((int) $now->format('Y'), 1),
                'fhir_uuid' => Str::uuid()->toString(),
                'patient_user_id' => $patient1Id,
                'blood_type' => 'O+',
                'allergies' => json_encode(['Penicilina', 'Dipirona']),
                'medical_history' => 'Hipertensión arterial esencial (10 años) en tratamiento regular.',
                'surgical_history' => 'Reparación artroscópica de manguito rotador (2015).',
                'family_history' => 'Padre con cardiopatía isquémica crónica; madre con diabetes mellitus tipo 2.',
                'chronic_medications' => json_encode(['Losartán 50 mg VO cada 24h', 'Ácido Acetilsalicílico 81 mg VO']),
                'emergency_contact_name' => 'Carlos Aliano',
                'emergency_contact_phone' => '+58 414-2901180',
                'emergency_contact_relationship' => 'Esposo',
                'status' => 'active',
                'opened_by_user_id' => $openerId,
                'opened_at' => $now->copy()->subDays(12),
                'created_at' => $now->copy()->subDays(12),
                'updated_at' => $now,
            ]);

            // Emergency episode with specialist booking referral
            $emgEpisodeId = DB::table('clinical_episodes')->insertGetId([
                'medical_record_id' => $record1Id,
                'episode_code' => 'EP-EMG-'.$now->format('Y').'-0001',
                'episode_type' => ClinicalEpisodeType::Emergency->value,
                'status' => ClinicalEpisodeStatus::Referred->value,
                'triage_level' => 'II',
                'ambulatory_id' => $ambulatoryId,
                'medical_specialty_id' => $specialtyId,
                'attending_doctor_id' => $doctorRow?->id,
                'chief_complaint' => 'Dolor torácico opresivo y crisis hipertensiva (176/104 mmHg).',
                'primary_diagnosis_code' => 'BA00',
                'primary_diagnosis_name' => 'Hipertensión esencial con urgencia hipertensiva',
                'opened_by_user_id' => $openerId,
                'opened_at' => $now->copy()->subDays(3),
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDays(2),
            ]);

            DB::table('clinical_activities')->insert([
                'medical_record_id' => $record1Id,
                'clinical_episode_id' => $emgEpisodeId,
                'activity_code' => 'ACT-'.$now->format('Y').'-00001',
                'activity_type' => ClinicalActivityType::EmergencyAttention->value,
                'title' => 'Ingreso por Emergencia — Estabilización hemodinámica',
                'medical_specialty_id' => $specialtyId,
                'doctor_id' => $doctorRow?->id,
                'ambulatory_id' => $ambulatoryId,
                'subjective' => 'Paciente refiere opresión precordial leve de 2 horas de evolución acompañada de cefalea occipital.',
                'objective' => 'Consciente, orientada, ruidos cardíacos rítmicos sin soplos. EKG sin elevación del ST.',
                'assessment' => 'Urgencia hipertensiva sin daño agudo de órgano blanco.',
                'plan' => 'Captopril 25 mg SL, observación 4 horas, solicitud de troponinas + perfil metabólico y referencia a Cardiología.',
                'vitals' => json_encode([
                    'blood_pressure' => '176/104',
                    'heart_rate' => 96,
                    'resp_rate' => 20,
                    'temperature' => 36.6,
                    'spo2' => 97,
                ]),
                'diagnosis_code' => 'BA00',
                'diagnosis_name' => 'Urgencia hipertensiva',
                'performed_by_user_id' => $openerId,
                'occurred_at' => $now->copy()->subDays(3),
                'created_at' => $now->copy()->subDays(3),
                'updated_at' => $now->copy()->subDays(3),
            ]);

            DB::table('clinical_activities')->insert([
                'medical_record_id' => $record1Id,
                'clinical_episode_id' => $emgEpisodeId,
                'activity_code' => 'ACT-'.$now->format('Y').'-00002',
                'activity_type' => ClinicalActivityType::LabExam->value,
                'title' => 'Troponina I ultrasensible + Perfil Lipídico y Renal',
                'ambulatory_id' => $ambulatoryId,
                'lab_test_name' => 'Troponina I + Creatinina + LDL',
                'lab_result_summary' => 'Troponina I: 4.2 ng/L (negativa) · Creatinina: 0.9 mg/dL · LDL: 158 mg/dL (elevado)',
                'lab_reference_range' => 'Troponina < 14 ng/L · LDL < 100 mg/dL',
                'lab_flag' => 'abnormal',
                'performed_by_user_id' => $openerId,
                'occurred_at' => $now->copy()->subDays(3)->addHours(2),
                'created_at' => $now->copy()->subDays(3)->addHours(2),
                'updated_at' => $now->copy()->subDays(3)->addHours(2),
            ]);

            $bookingId = DB::table('appointment_bookings')->insertGetId([
                'code' => 'CIT-'.$now->format('Y').'-9001',
                'patient_user_id' => $patient1Id,
                'outpatient_center' => 'Ambulatorio Sede Central Chacao',
                'outpatient_location' => 'Chacao, Caracas',
                'medical_specialty_id' => $specialtyId,
                'specialty_name' => $specialtyName,
                'doctor_id' => $doctorRow?->id,
                'doctor_name' => $doctorName,
                'doctor_specialty_label' => $specialtyName,
                'appointment_date' => $now->copy()->addDays(2)->format('Y-m-d'),
                'appointment_time' => '09:30',
                'consultation_reason' => 'Seguimiento post-emergencia por crisis hipertensiva (Episodio EP-EMG-'.$now->format('Y').'-0001)',
                'lab_exams' => json_encode([]),
                'status' => 'confirmed',
                'created_at' => $now->copy()->subDays(3)->addHours(3),
                'updated_at' => $now->copy()->subDays(3)->addHours(3),
            ]);

            DB::table('clinical_activities')->insert([
                'medical_record_id' => $record1Id,
                'clinical_episode_id' => $emgEpisodeId,
                'activity_code' => 'ACT-'.$now->format('Y').'-00003',
                'activity_type' => ClinicalActivityType::SpecialistReferral->value,
                'title' => 'Cita a Especialista generada desde Emergencia ('.$specialtyName.')',
                'medical_specialty_id' => $specialtyId,
                'doctor_id' => $doctorRow?->id,
                'ambulatory_id' => $ambulatoryId,
                'appointment_booking_id' => $bookingId,
                'assessment' => 'Paciente estabilizada (PA 134/84 mmHg). Requiere ajuste antihipertensivo y ecocardiograma ambulatorio.',
                'plan' => 'Cita confirmada código CIT-'.$now->format('Y').'-9001 con '.$doctorName.' ('.$specialtyName.').',
                'performed_by_user_id' => $openerId,
                'occurred_at' => $now->copy()->subDays(3)->addHours(3),
                'created_at' => $now->copy()->subDays(3)->addHours(3),
                'updated_at' => $now->copy()->subDays(3)->addHours(3),
            ]);

            // Outpatient consultation episode with follow-up
            $conEpisodeId = DB::table('clinical_episodes')->insertGetId([
                'medical_record_id' => $record1Id,
                'episode_code' => 'EP-CON-'.$now->format('Y').'-0002',
                'episode_type' => ClinicalEpisodeType::OutpatientConsultation->value,
                'status' => ClinicalEpisodeStatus::InFollowup->value,
                'ambulatory_id' => $ambulatoryId,
                'medical_specialty_id' => $specialtyId,
                'attending_doctor_id' => $doctorRow?->id,
                'chief_complaint' => 'Control metabólico y dislipidemia mixta.',
                'primary_diagnosis_code' => '5C80',
                'primary_diagnosis_name' => 'Hiperlipoproteinemia / Dislipidemia mixta',
                'opened_by_user_id' => $openerId,
                'opened_at' => $now->copy()->subDays(10),
                'created_at' => $now->copy()->subDays(10),
                'updated_at' => $now->copy()->subDays(1),
            ]);

            DB::table('clinical_activities')->insert([
                'medical_record_id' => $record1Id,
                'clinical_episode_id' => $conEpisodeId,
                'activity_code' => 'ACT-'.$now->format('Y').'-00004',
                'activity_type' => ClinicalActivityType::PlannedConsultation->value,
                'title' => 'Consulta Médica Planificada — Valoración cardiovascular inicial',
                'medical_specialty_id' => $specialtyId,
                'doctor_id' => $doctorRow?->id,
                'ambulatory_id' => $ambulatoryId,
                'subjective' => 'Acude a control programado de presión arterial y perfil lipídico.',
                'objective' => 'IMC 26.4 kg/m², PA 132/82 mmHg, FC 74 lpm, auscultación cardiopulmonar normal.',
                'assessment' => 'Hipertensión controlada + LDL limítrofe.',
                'plan' => 'Iniciar Atorvastatina 20 mg nocturna, plan nutricional DASH y reevaluación en 10 días.',
                'vitals' => json_encode([
                    'blood_pressure' => '132/82',
                    'heart_rate' => 74,
                    'resp_rate' => 16,
                    'temperature' => 36.5,
                    'spo2' => 98,
                ]),
                'diagnosis_code' => '5C80',
                'diagnosis_name' => 'Dislipidemia mixta',
                'performed_by_user_id' => $openerId,
                'occurred_at' => $now->copy()->subDays(10),
                'created_at' => $now->copy()->subDays(10),
                'updated_at' => $now->copy()->subDays(10),
            ]);

            DB::table('clinical_activities')->insert([
                'medical_record_id' => $record1Id,
                'clinical_episode_id' => $conEpisodeId,
                'activity_code' => 'ACT-'.$now->format('Y').'-00005',
                'activity_type' => ClinicalActivityType::EpisodeFollowup->value,
                'title' => 'Seguimiento de Episodio — Revisión de tolerancia a estatina',
                'medical_specialty_id' => $specialtyId,
                'doctor_id' => $doctorRow?->id,
                'ambulatory_id' => $ambulatoryId,
                'subjective' => 'Buena adherencia a tratamiento, sin mialgias ni intolerancia gástrica.',
                'objective' => 'PA 128/80 mmHg, FC 72 lpm, SpO2 99%.',
                'assessment' => 'Evolución favorable en seguimiento ambulatorio.',
                'plan' => 'Mantener esquema actual y repetir perfil lipídico en 8 semanas.',
                'vitals' => json_encode([
                    'blood_pressure' => '128/80',
                    'heart_rate' => 72,
                    'resp_rate' => 16,
                    'temperature' => 36.4,
                    'spo2' => 99,
                ]),
                'performed_by_user_id' => $openerId,
                'occurred_at' => $now->copy()->subDay(),
                'created_at' => $now->copy()->subDay(),
                'updated_at' => $now->copy()->subDay(),
            ]);
        }
    }

    public function down(): void
    {
        $module = DB::table('modules')->where('name', 'medical-records')->first();

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        DB::table('permissions')->where('module', 'medical-records')->delete();
    }
};
