<?php

use App\Enums\AppointmentModality;
use App\Enums\ModuleType;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\PatientDocument;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Inertia\Testing\AssertableInertia as Assert;

it('registers patient-dashboard as a consulta module and enforces role and permission access', function (): void {
    $this->get('/patient-dashboard')->assertRedirect('/login');

    $module = Module::query()->where('name', 'patient-dashboard')->firstOrFail();
    expect($module->display_name)->toBe('Dashboard Pacientes')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'patient-dashboard.read')->exists())->toBeTrue();

    // Role without permission is forbidden
    $restrictedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-panel'], ['name' => 'Sin Acceso']);
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/patient-dashboard')
        ->assertForbidden();

    // Patient role can access Dashboard Pacientes
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->where('documentsCount', 0)
            ->has('appointments', 0)
        );

    // Superuser can also open Dashboard Pacientes
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->where('documentsCount', 0)
            ->has('appointments', 0)
        );
});

it('loads only real patient appointments mapped by modality and hides cancelled or other patients bookings', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $otherPatient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $otherPatient->roles()->sync([$patientRole->id]);

    $healthCenter = HealthCenter::factory()->create([
        'name' => 'Clínica Universitaria Central',
        'description' => 'Av. Libertador, Torre Principal',
        'google_maps_url' => 'https://www.google.com/maps?q=10.50,-66.90',
    ]);

    $ambulatory = Ambulatory::factory()->create([
        'health_center_id' => $healthCenter->id,
        'name' => 'Sede Altamira',
        'description' => 'Av. San Juan Bosco, Edif. Salud',
        'google_maps_url' => 'https://www.google.com/maps?q=10.49,-66.85',
    ]);

    $specialty = MedicalSpecialty::query()->firstOrCreate(
        ['name' => 'Cardiología'],
        ['description' => 'Atención cardiovascular', 'is_active' => true]
    );

    $doctorUser = User::factory()->create(['name' => 'Dra. Valeria Quintero']);
    UsersProfile::factory()->create([
        'user_id' => $doctorUser->id,
        'created_by_user_id' => $doctorUser->id,
        'first_name' => 'Valeria',
        'last_name' => 'Quintero',
        'photo_path' => 'avatars/doctors/doctor-01.svg',
    ]);

    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'created_by_user_id' => $doctorUser->id,
    ]);

    $slot = AppointmentSlot::query()->create([
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 304',
        'slot_date' => now()->addDay()->toDateString(),
        'start_time' => '09:15',
        'end_time' => '09:45',
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 2,
    ]);

    $inPersonBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-1001',
        'patient_user_id' => $patient->id,
        'health_center_id' => $healthCenter->id,
        'ambulatory_id' => $ambulatory->id,
        'appointment_slot_id' => $slot->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Cardiología',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 2,
        'doctor_name' => 'Dra. Valeria Quintero',
        'doctor_specialty_label' => 'Cardióloga Intervencionista',
        'outpatient_center' => 'Sede Altamira',
        'outpatient_location' => 'Av. San Juan Bosco, Edif. Salud',
        'appointment_date' => now()->addDay()->toDateString(),
        'appointment_time' => '09:15',
        'consultation_reason' => 'Control hipertensión arterial',
        'status' => 'confirmed',
    ]);

    PatientDocument::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_booking_id' => $inPersonBooking->id,
        'uploaded_by_user_id' => $patient->id,
    ]);

    AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-1002',
        'patient_user_id' => $patient->id,
        'health_center_id' => $healthCenter->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Medicina General',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::Video->value,
        'queue_number' => 1,
        'doctor_name' => 'Dra. Valeria Quintero',
        'doctor_specialty_label' => 'Médico Internista',
        'outpatient_center' => 'Telemedicina',
        'outpatient_location' => 'Sala virtual',
        'appointment_date' => now()->addDays(2)->toDateString(),
        'appointment_time' => '10:30',
        'consultation_reason' => 'Revisión de perfil general',
        'status' => 'confirmed',
    ]);

    AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-1003',
        'patient_user_id' => $patient->id,
        'health_center_id' => $healthCenter->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Laboratorio Clínico',
        'appointment_modality' => AppointmentModality::Laboratory->value,
        'queue_number' => 4,
        'doctor_name' => 'Bioanalista Jefe',
        'doctor_specialty_label' => null,
        'outpatient_center' => 'Laboratorio Central Sede Altamira',
        'outpatient_location' => 'Planta Baja · Módulo B',
        'appointment_date' => now()->addDays(3)->toDateString(),
        'appointment_time' => '07:30',
        'consultation_reason' => 'Hematología completa y glucemia',
        'lab_exams' => ['Hematología completa', 'Glucemia en ayunas'],
        'status' => 'confirmed',
    ]);

    AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-0999',
        'patient_user_id' => $patient->id,
        'health_center_id' => $healthCenter->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Dermatología',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 1,
        'doctor_name' => 'Dra. Valeria Quintero',
        'doctor_specialty_label' => 'Dermatóloga',
        'outpatient_center' => 'Sede Altamira',
        'outpatient_location' => 'Av. San Juan Bosco, Edif. Salud',
        'appointment_date' => now()->subDays(4)->toDateString(),
        'appointment_time' => '11:00',
        'consultation_reason' => 'Evaluación dermatológica',
        'status' => 'completed',
    ]);

    // Cancelled appointment for same patient must be excluded
    AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-9998',
        'patient_user_id' => $patient->id,
        'specialty_name' => 'Cita Cancelada',
        'appointment_modality' => AppointmentModality::InPerson->value,
        'status' => 'cancelled',
    ]);

    // Active appointment belonging to another patient must be excluded
    AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-9997',
        'patient_user_id' => $otherPatient->id,
        'specialty_name' => 'Cita Otro Paciente',
        'appointment_modality' => AppointmentModality::Video->value,
        'status' => 'confirmed',
    ]);

    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->where('documentsCount', 1)
            ->has('appointments', 4)
            ->where('appointments.0.code', 'CIT-2026-1001')
            ->where('appointments.0.modality', 'presencial')
            ->where('appointments.0.status', 'scheduled')
            ->where('appointments.0.badgeLabel', 'Presencial')
            ->where('appointments.0.title', 'Consulta Médica - Cardiología')
            ->where('appointments.0.provider', 'Dra. Valeria Quintero')
            ->where('appointments.0.providerPhoto', '/avatars/doctors/doctor-01.svg')
            ->where('appointments.0.location', 'Sede Altamira · Consultorio 304')
            ->where('appointments.0.googleMapsUrl', 'https://www.google.com/maps?q=10.49,-66.85')
            ->where('appointments.0.documentsCount', 1)
            ->where('appointments.0.preparationNotice', null)
            ->has('appointments.0.instructions', 5)
            ->where('appointments.0.instructions.1', 'Llega con al menos 15 minutos de anticipación y presenta tu documento de identidad vigente en recepción.')
            ->where('appointments.0.instructions.3', 'Asiste con máximo un (1) acompañante si lo requieres, mantén tu teléfono en silencio y usa mascarilla si presentas síntomas respiratorios.')
            ->where('appointments.1.code', 'CIT-2026-1002')
            ->where('appointments.1.modality', 'video')
            ->where('appointments.1.status', 'scheduled')
            ->where('appointments.1.badgeLabel', 'Videollamada')
            ->where('appointments.1.title', 'Videoconsulta - Medicina General')
            ->where('appointments.1.preparationNotice', null)
            ->where('appointments.2.code', 'CIT-2026-1003')
            ->where('appointments.2.modality', 'laboratorio')
            ->where('appointments.2.status', 'scheduled')
            ->where('appointments.2.badgeLabel', 'Laboratorio')
            ->where('appointments.2.provider', 'Laboratorio Central Sede Altamira')
            ->where('appointments.2.providerPhoto', null)
            ->where('appointments.2.labExamsCount', 2)
            ->where('appointments.2.preparationNotice', 'Presenta tu código CIT-2026-1003 y verifica requisitos de ayuno para tus 2 estudio(s).')
            ->where('appointments.3.code', 'CIT-2026-0999')
            ->where('appointments.3.status', 'completed')
            ->where('appointments.3.title', 'Consulta Médica - Dermatología')
        );
});
