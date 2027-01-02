<?php

use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\FamilyRelationshipType;
use App\Enums\ModuleType;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\PatientDocument;
use App\Models\PatientRelative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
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
            ->has('promotions')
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
            ->has('promotions')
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

it('displays managed minor relative appointments and eligible beneficiaries on patient dashboard', function (): void {
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'patient-dashboard.read'],
        ['name' => 'patient-dashboard.read', 'module' => 'patient_dashboard']
    );
    $role = Role::query()->firstOrCreate(
        ['slug' => 'paciente-dashboard-phase1'],
        ['name' => 'Paciente']
    );
    $moduleIds = Module::query()->whereIn('name', ['patient-dashboard', 'patient_dashboard'])->pluck('id')->all();
    if ($moduleIds !== []) {
        $role->modules()->syncWithoutDetaching($moduleIds);
    }
    $owner = User::factory()->create([
        'name' => 'Carlos Titular',
        'active_role_id' => $role->id,
    ]);
    $owner->roles()->syncWithoutDetaching([$role->id]);
    $owner->permissions()->syncWithoutDetaching([$permission->id]);
    UsersProfile::query()->create([
        'user_id' => $owner->id,
        'created_by_user_id' => $owner->id,
        'first_name' => 'Carlos',
        'last_name' => 'Titular',
        'nacionality' => 'V',
        'dni' => '18111222',
        'birth_date' => '1988-03-10',
        'gender' => 'M',
        'phone_mobile' => '+58 412 1112233',
    ]);

    $minor = User::factory()->create([
        'name' => 'Sofía Pérez',
        'email' => null,
        'is_dependent_account' => true,
    ]);
    UsersProfile::query()->create([
        'user_id' => $minor->id,
        'created_by_user_id' => $owner->id,
        'first_name' => 'Sofía',
        'last_name' => 'Pérez',
        'nacionality' => 'V',
        'dni' => null,
        'birth_date' => now()->subYears(8)->toDateString(),
        'gender' => 'F',
        'phone_mobile' => '+58 412 1112233',
    ]);

    PatientRelative::query()->create([
        'user_id' => $owner->id,
        'relative_user_id' => $minor->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
        'management_mode' => RelativeManagementMode::MinorDependent->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
    ]);

    AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-2001',
        'patient_user_id' => $minor->id,
        'booked_by_user_id' => $owner->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'specialty_name' => 'Pediatría',
        'appointment_date' => now()->addDays(4)->toDateString(),
        'appointment_time' => '10:00',
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    $this->actingAs($owner)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('eligibleBeneficiaries', 2)
            ->has('appointments', 1)
            ->where('appointments.0.code', 'CIT-2026-2001')
            ->where('appointments.0.isForRelative', true)
            ->where('appointments.0.beneficiaryUserId', $minor->id)
            ->where('appointments.0.beneficiaryName', 'Sofía Pérez')
            ->where('appointments.0.rawStatus', 'pending_confirmation')
            ->where('appointments.0.statusLabel', 'Por confirmar')
            ->where('appointments.0.canCancelOrReschedule', true)
        );
});

it('allows patient to reschedule and cancel at least 24 hours before consultation day and blocks inside 24 hours', function (): void {
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'patient-dashboard.read'],
        ['name' => 'patient-dashboard.read', 'module' => 'patient_dashboard']
    );
    $role = Role::query()->firstOrCreate(
        ['slug' => 'paciente-dashboard-phase1'],
        ['name' => 'Paciente']
    );
    $moduleIds = Module::query()->whereIn('name', ['patient-dashboard', 'patient_dashboard'])->pluck('id')->all();
    if ($moduleIds !== []) {
        $role->modules()->syncWithoutDetaching($moduleIds);
    }
    $patient = User::factory()->create(['active_role_id' => $role->id]);
    $patient->roles()->syncWithoutDetaching([$role->id]);
    $patient->permissions()->syncWithoutDetaching([$permission->id]);

    $center = HealthCenter::query()->create(['name' => 'Centro Clínico Sur', 'is_active' => true]);
    $ambulatory = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);
    $doctor = Doctor::factory()->create(['is_active' => true]);

    $originalDate = now()->addDays(4)->toDateString();
    $targetDate = now()->addDays(6)->toDateString();

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Mañana',
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'period_type' => SchedulePeriod::Weekly->value,
        'start_date' => now()->toDateString(),
        'end_date' => now()->addMonth()->toDateString(),
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [0, 1, 2, 3, 4, 5, 6],
        'is_active' => true,
        'created_by_user_id' => $patient->id,
    ]);

    $slot1 = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $originalDate,
        'start_time' => '09:00',
        'end_time' => '09:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Booked->value,
        'patient_name' => $patient->name,
    ]);

    $slot2 = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $targetDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    $booking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-3001',
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Cardiología',
        'doctor_id' => $doctor->id,
        'appointment_slot_id' => $slot1->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'appointment_date' => $originalDate,
        'appointment_time' => '09:00',
        'queue_number' => 1,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $this->actingAs($patient)
        ->getJson("/patient-dashboard/appointments/{$booking->id}/reschedule-options")
        ->assertOk()
        ->assertJsonPath('days.0.dateIso', $targetDate);

    $this->actingAs($patient)
        ->post("/patient-dashboard/appointments/{$booking->id}/reschedule", [
            'appointment_date' => $targetDate,
            'appointment_slot_id' => $slot2->id,
        ])
        ->assertRedirect();

    expect($slot1->refresh()->status)->toBe(SlotStatus::Available)
        ->and($slot2->refresh()->status)->toBe(SlotStatus::Booked)
        ->and($booking->refresh()->appointment_date?->toDateString())->toBe($targetDate)
        ->and(AppointmentBookingStatusHistory::query()
            ->where('appointment_booking_id', $booking->id)
            ->where('event_type', 'rescheduled')
            ->exists())->toBeTrue();

    $this->actingAs($patient)
        ->post("/patient-dashboard/appointments/{$booking->id}/cancel", [
            'cancellation_reason' => 'Viaje imprevisto',
        ])
        ->assertRedirect();

    expect($booking->refresh()->status)->toBe(AppointmentBookingStatus::Cancelled->value)
        ->and($booking->cancellation_reason)->toBe('Viaje imprevisto')
        ->and($slot2->refresh()->status)->toBe(SlotStatus::Available)
        ->and(AppointmentBookingStatusHistory::query()
            ->where('appointment_booking_id', $booking->id)
            ->where('event_type', 'cancelled')
            ->exists())->toBeTrue();

    // Within 24h before consultation day (tomorrow 00:00 - 24h = today 00:00, which has already passed)
    $nearBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2026-3002',
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Cardiología',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'appointment_date' => now()->addDay()->toDateString(),
        'appointment_time' => '09:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $this->actingAs($patient)
        ->post("/patient-dashboard/appointments/{$nearBooking->id}/cancel", [
            'cancellation_reason' => 'Intento tardío',
        ])
        ->assertSessionHasErrors('appointment_date');

    expect($nearBooking->refresh()->status)->toBe(AppointmentBookingStatus::Confirmed->value);

    $this->actingAs($patient)
        ->post("/patient-dashboard/appointments/{$nearBooking->id}/reschedule", [
            'appointment_date' => $targetDate,
            'appointment_slot_id' => $slot2->id,
        ])
        ->assertSessionHasErrors('appointment_date');

    expect($nearBooking->refresh()->appointment_date?->toDateString())->toBe(now()->addDay()->toDateString());
});

it('reopens same-day slot on staff cancellation only when turn has not elapsed and schedule is active', function (): void {
    $frozenNow = CarbonImmutable::today()->setTime(11, 0);
    CarbonImmutable::setTestNow($frozenNow);

    try {
        $actor = User::factory()->create();
        $center = HealthCenter::query()->create(['name' => 'Centro Hoy', 'is_active' => true]);
        $ambulatory = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
        $specialty = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna', 'is_active' => true]);
        $doctor = Doctor::factory()->create(['is_active' => true]);

        $schedule = AppointmentSchedule::query()->create([
            'name' => 'Jornada Completa',
            'health_center_id' => $center->id,
            'ambulatory_id' => $ambulatory->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => $frozenNow->toDateString(),
            'end_date' => $frozenNow->toDateString(),
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '16:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'work_days' => [0, 1, 2, 3, 4, 5, 6],
            'is_active' => true,
            'created_by_user_id' => $actor->id,
        ]);

        $futureTodaySlot = AppointmentSlot::query()->create([
            'appointment_schedule_id' => $schedule->id,
            'health_center_id' => $center->id,
            'ambulatory_id' => $ambulatory->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'slot_date' => $frozenNow->toDateString(),
            'start_time' => '14:00',
            'end_time' => '15:00',
            'slot_type' => SlotType::Attention->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'queue_number' => 2,
            'visibility' => SlotVisibility::Public->value,
            'capacity' => 1,
            'status' => SlotStatus::Booked->value,
        ]);

        $elapsedTodaySlot = AppointmentSlot::query()->create([
            'appointment_schedule_id' => $schedule->id,
            'health_center_id' => $center->id,
            'ambulatory_id' => $ambulatory->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'slot_date' => $frozenNow->toDateString(),
            'start_time' => '08:00',
            'end_time' => '09:00',
            'slot_type' => SlotType::Attention->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'queue_number' => 1,
            'visibility' => SlotVisibility::Public->value,
            'capacity' => 1,
            'status' => SlotStatus::Booked->value,
        ]);

        $futureTodayBooking = AppointmentBooking::factory()->create([
            'code' => 'CIT-2026-4001',
            'health_center_id' => $center->id,
            'ambulatory_id' => $ambulatory->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'appointment_slot_id' => $futureTodaySlot->id,
            'appointment_date' => $frozenNow->toDateString(),
            'appointment_time' => '14:00',
            'status' => AppointmentBookingStatus::Confirmed->value,
        ]);

        $elapsedTodayBooking = AppointmentBooking::factory()->create([
            'code' => 'CIT-2026-4002',
            'health_center_id' => $center->id,
            'ambulatory_id' => $ambulatory->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'appointment_slot_id' => $elapsedTodaySlot->id,
            'appointment_date' => $frozenNow->toDateString(),
            'appointment_time' => '08:00',
            'status' => AppointmentBookingStatus::Confirmed->value,
        ]);

        $lifecycle = app(AppointmentLifecycleServiceInterface::class);

        $lifecycle->cancelBooking($futureTodayBooking, $actor, 'Liberación turno vespertino', enforce24HourWindow: false);
        $lifecycle->cancelBooking($elapsedTodayBooking, $actor, 'Turno matutino vencido', enforce24HourWindow: false);

        expect($futureTodaySlot->refresh()->status)->toBe(SlotStatus::Available)
            ->and($elapsedTodaySlot->refresh()->status)->toBe(SlotStatus::Booked);
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('shares patientNavCounts on all patient screens and omits them for non-patients on settings', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $relativeUser = User::factory()->create(['active_role_id' => $patientRole->id]);
    PatientRelative::query()->create([
        'user_id' => $patient->id,
        'relative_user_id' => $relativeUser->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
        'management_mode' => RelativeManagementMode::MinorDependent->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
    ]);

    PatientDocument::factory()->count(2)->create([
        'patient_user_id' => $patient->id,
        'uploaded_by_user_id' => $patient->id,
    ]);

    foreach ([
        '/patient-dashboard',
        '/patient-dashboard/relatives',
        '/patient-dashboard/documents',
        '/settings/profile',
    ] as $url) {
        $this->actingAs($patient)
            ->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('patientNavCounts.relativesCount', 1)
                ->where('patientNavCounts.documentsCount', 2)
            );
    }

    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $this->actingAs($doctor)
        ->get('/settings/profile')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('patientNavCounts', null)
        );
});

it('hides turn number before check-in, shows arrival_order after check-in, supports monthly reschedule options, and emits turn-free reschedule toast', function (): void {
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'patient-dashboard.read'],
        ['name' => 'patient-dashboard.read', 'module' => 'patient_dashboard'],
    );
    $role = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $moduleIds = Module::query()->whereIn('name', ['patient-dashboard', 'patient_dashboard'])->pluck('id')->all();
    if ($moduleIds !== []) {
        $role->modules()->syncWithoutDetaching($moduleIds);
    }

    $patient = User::factory()->create(['active_role_id' => $role->id]);
    $patient->roles()->syncWithoutDetaching([$role->id]);
    $patient->permissions()->syncWithoutDetaching([$permission->id]);

    $center = HealthCenter::factory()->create(['name' => 'Centro Turnos', 'is_active' => true]);
    $ambulatory = Ambulatory::factory()->create([
        'name' => 'Sede Turnos',
        'health_center_id' => $center->id,
        'opening_time' => '07:30',
        'closing_time' => '18:00',
        'is_active' => true,
    ]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Neurología']);
    $doctorUser = User::factory()->create(['name' => 'Dr. Alejandro Herrera']);
    $doctor = Doctor::query()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'MPPS-991122',
        'is_active' => true,
    ]);
    $doctor->specialties()->sync([$specialty->id]);
    $doctor->ambulatories()->sync([$ambulatory->id]);
    $doctor->healthCenters()->sync([$center->id]);

    $todayStr = now()->toDateString();
    $originalDate = now()->addDays(4)->toDateString();
    $targetDate = now()->addDays(6)->toDateString();
    $futureMonthDate = now()->addMonthsNoOverflow(2)->startOfMonth()->addDays(4)->toDateString();
    $futureMonth = substr($futureMonthDate, 0, 7);

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Turnos',
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'period_type' => SchedulePeriod::Weekly->value,
        'start_date' => $todayStr,
        'end_date' => now()->addMonthsNoOverflow(3)->toDateString(),
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [0, 1, 2, 3, 4, 5, 6],
        'is_active' => true,
        'created_by_user_id' => $patient->id,
    ]);

    $originalSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $originalDate,
        'start_time' => '08:00',
        'end_time' => '08:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Booked->value,
        'patient_name' => $patient->name,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $todayStr,
        'start_time' => '09:00',
        'end_time' => '09:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    $targetSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $targetDate,
        'start_time' => '09:30',
        'end_time' => '10:00',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $futureMonthDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    $uncheckedBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-4001',
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Neurología',
        'doctor_id' => $doctor->id,
        'appointment_slot_id' => $originalSlot->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'appointment_date' => $originalDate,
        'appointment_time' => '08:00',
        'queue_number' => 1,
        'checked_in_at' => null,
        'arrival_order' => null,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $checkedInBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-4002',
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatory->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Neurología',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'appointment_date' => now()->addDays(2)->toDateString(),
        'appointment_time' => '10:00',
        'queue_number' => 1,
        'checked_in_at' => now(),
        'arrival_order' => 3,
        'status' => AppointmentBookingStatus::WaitingAttention->value,
    ]);

    $this->actingAs($patient)
        ->get(route('patient-dashboard.index', ['role' => 'paciente']))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($uncheckedBooking, $checkedInBooking): void {
            $appointments = collect($page->toArray()['props']['appointments'] ?? []);
            $unchecked = $appointments->firstWhere('bookingId', $uncheckedBooking->id);
            $checked = $appointments->firstWhere('bookingId', $checkedInBooking->id);

            expect($unchecked)->not->toBeNull()
                ->and($unchecked['branchOpeningTimeLabel'])->toBe('07:30 AM')
                ->and($unchecked['branchClosingTimeLabel'])->toBe('06:00 PM')
                ->and($unchecked['dateTime'])->not->toContain('Turno #')
                ->and($unchecked['dateTime'])->not->toContain('08:00')
                ->and($unchecked['dateTime'])->not->toContain('AM')
                ->and($unchecked['dateTime'])->not->toContain('PM')
                ->and($unchecked['dateLabel'])->toBe($unchecked['dateTime'])
                ->and($unchecked['queueNumber'])->toBeNull()
                ->and($unchecked['instructions'][0])->toContain('La atención es por orden de llegada el día de la cita.')
                ->and($unchecked['instructions'][0])->not->toContain('Turno #')
                ->and($checked)->not->toBeNull()
                ->and($checked['dateTime'])->toContain('Turno #3')
                ->and($checked['dateTime'])->not->toContain('10:00')
                ->and($checked['dateTime'])->not->toContain('AM')
                ->and($checked['dateTime'])->not->toContain('PM')
                ->and($checked['dateLabel'])->not->toContain('Turno #3')
                ->and($checked['dateLabel'])->not->toContain('10:00')
                ->and($checked['queueNumber'])->toBe(3)
                ->and($checked['instructions'][0])->toContain('Turno #3');
        });

    $optionsResponse = $this->actingAs($patient)
        ->getJson(route('patient-dashboard.appointments.reschedule-options', [
            'role' => 'paciente',
            'booking' => $uncheckedBooking->id,
        ]))
        ->assertOk()
        ->assertJsonStructure([
            'today',
            'availability' => [
                'month',
                'first_available_date',
                'available_months',
                'days',
                'day_summaries',
            ],
            'days',
        ]);

    $returnedDays = $optionsResponse->json('availability.days');
    expect($returnedDays)->not->toHaveKey($todayStr)
        ->and($returnedDays)->not->toHaveKey($originalDate);

    $futureResponse = $this->actingAs($patient)
        ->getJson(route('patient-dashboard.appointments.reschedule-options', [
            'role' => 'paciente',
            'booking' => $uncheckedBooking->id,
            'month' => $futureMonth,
        ]))
        ->assertOk()
        ->assertJsonPath('availability.month', $futureMonth);

    expect($futureResponse->json('availability.days'))->toHaveKey($futureMonthDate);

    $this->actingAs($patient)
        ->post(route('patient-dashboard.appointments.reschedule', [
            'role' => 'paciente',
            'booking' => $uncheckedBooking->id,
        ]), [
            'appointment_date' => $targetDate,
            'appointment_slot_id' => $targetSlot->id,
        ])
        ->assertRedirect();

    $toastMessage = (string) session('inertia.flash_data.toast.message');
    expect($toastMessage)
        ->toContain('La atención es por orden de llegada el día de la cita.')
        ->not->toContain('Turno #');
});

test('omits appointment time for in-person and laboratory cards while keeping video time', function (): void {
    $patientRole = Role::firstOrCreate(['name' => 'paciente'], ['description' => 'Rol paciente']);
    $patient = User::factory()->create();
    $patient->roles()->attach($patientRole->id);

    $center = HealthCenter::factory()->create(['name' => 'Hospital Prueba']);
    $ambulatoryWithoutHours = Ambulatory::factory()->create([
        'health_center_id' => $center->id,
        'name' => 'Ambulatorio Sin Horario',
        'opening_time' => null,
        'closing_time' => null,
    ]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna']);
    $doctor = Doctor::factory()->create();

    $inPersonNoHours = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-5001',
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatoryWithoutHours->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Medicina Interna',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'appointment_date' => now()->addDays(4)->toDateString(),
        'appointment_time' => '08:15',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $labBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-5002',
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatoryWithoutHours->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Laboratorio Clínico',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::Laboratory->value,
        'appointment_date' => now()->addDays(5)->toDateString(),
        'appointment_time' => '07:45',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $videoBooking = AppointmentBooking::factory()->create([
        'code' => 'CIT-2027-5003',
        'patient_user_id' => $patient->id,
        'booked_by_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $ambulatoryWithoutHours->id,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => 'Medicina Interna',
        'doctor_id' => $doctor->id,
        'appointment_modality' => AppointmentModality::Video->value,
        'appointment_date' => now()->addDays(6)->toDateString(),
        'appointment_time' => '09:30',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $this->actingAs($patient)
        ->get(route('patient-dashboard.index', ['role' => 'paciente']))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($inPersonNoHours, $labBooking, $videoBooking): void {
            $appointments = collect($page->toArray()['props']['appointments'] ?? []);
            $inPerson = $appointments->firstWhere('bookingId', $inPersonNoHours->id);
            $lab = $appointments->firstWhere('bookingId', $labBooking->id);
            $video = $appointments->firstWhere('bookingId', $videoBooking->id);

            expect($inPerson)->not->toBeNull()
                ->and($inPerson['branchOpeningTimeLabel'])->toBeNull()
                ->and($inPerson['dateTime'])->not->toContain('08:15')
                ->and($inPerson['dateTime'])->not->toContain('AM')
                ->and($inPerson['dateTime'])->not->toContain('PM')
                ->and($inPerson['dateLabel'])->toBe($inPerson['dateTime'])
                ->and($lab)->not->toBeNull()
                ->and($lab['dateTime'])->not->toContain('07:45')
                ->and($lab['dateTime'])->not->toContain('AM')
                ->and($lab['dateTime'])->not->toContain('PM')
                ->and($lab['dateLabel'])->toBe($lab['dateTime'])
                ->and($video)->not->toBeNull()
                ->and($video['dateTime'])->toContain('09:30 AM')
                ->and($video['dateLabel'])->not->toContain('09:30 AM');
        });
});
