<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\FamilyRelationshipType;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\NonWorkingDayType;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AuditLog;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\NonWorkingDay;
use App\Models\PatientRelative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('renders admin dashboard mode for superuser and administrator', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    AuditLog::query()->create([
        'user_id' => $user->id,
        'action' => 'INSERT',
        'target_resource' => 'users.store',
        'target_id' => $user->id,
        'payload' => ['method' => 'POST'],
        'ip_address' => '127.0.0.1',
        'performed_at' => now(),
    ]);

    $this->actingAs($user)
        ->get('/dashboard/superusuario')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('superusuario/Dashboard')
            ->where('metrics.totalUsers', 1)
            ->where('metrics.totalAuditLogs', 1)
            ->has('recentUsers')
            ->has('recentAuditLogs', 1)
        );
});

it('renders clinical dashboard mode for nursing staff and doctor layered dashboard for doctors', function (): void {
    $nurseRole = Role::query()->firstOrCreate(
        ['slug' => 'enfermeria'],
        ['name' => 'Enfermería']
    );
    $nurseModule = Module::query()->firstOrCreate(
        ['name' => 'nurse-dashboard'],
        ['display_name' => 'Dashboard Enfermería']
    );
    $nurseRole->modules()->syncWithoutDetaching([$nurseModule->id]);

    $doctorRole = Role::query()->firstOrCreate(
        ['slug' => 'doctor'],
        ['name' => 'Doctor']
    );
    $doctorModule = Module::query()->firstOrCreate(
        ['name' => 'doctor-dashboard'],
        ['display_name' => 'Dashboard Doctores']
    );
    $doctorRole->modules()->syncWithoutDetaching([$doctorModule->id]);
    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $nurse = User::factory()->create(['active_role_id' => $nurseRole->id]);
    $nurse->roles()->sync([$nurseRole->id]);

    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);

    $doctorUser = User::factory()->create([
        'active_role_id' => $doctorRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctorProfile = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);
    $doctorProfile->healthCenters()->sync([$center->id]);
    $doctorProfile->ambulatories()->sync([$branch->id]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($nurse)
        ->get('/dashboard/enfermeria')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('enfermeria/Dashboard')
            ->where('clinicalMetrics.totalPatients', 1)
            ->has('recentPatients', 1)
            ->missing('recentUsers')
        );

    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $today = CarbonImmutable::now($clinicTimezone)->toDateString();

    AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'doctor_id' => $doctorProfile->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'appointment_date' => $today,
        'appointment_time' => '09:00',
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    $this->actingAs($doctorUser)
        ->get('/dashboard/doctor')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor/Dashboard')
            ->where('kpis.todayTotal', 1)
            ->where('kpis.inConsultationCount', 1)
            ->where('facilityContext.hasDoctorProfile', true)
            ->has('consultationBookings', 1)
            ->has('managementBookings', 0)
            ->has('historyBookings', 0)
        );
});

it('renders the independent assistance dashboard on /dashboard with facility-scoped KPIs and recent patients', function (): void {
    $assistanceRole = Role::query()->firstOrCreate(
        ['slug' => 'asistencial'],
        ['name' => 'Personal Asistencial']
    );
    $assistanceModule = Module::query()->firstOrCreate(
        ['name' => 'assistance-dashboard'],
        ['display_name' => 'Dashboard Personal Asistencial']
    );
    $assistanceRole->modules()->syncWithoutDetaching([$assistanceModule->id]);

    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $center = HealthCenter::factory()->create(['name' => 'Centro Médico Metropolitano', 'is_active' => true]);
    $branchMain = Ambulatory::factory()->create(['health_center_id' => $center->id, 'name' => 'Sede Central', 'is_active' => true]);
    $otherCenter = HealthCenter::factory()->create(['name' => 'Centro Médico Externo', 'is_active' => true]);
    $branchOther = Ambulatory::factory()->create(['health_center_id' => $otherCenter->id, 'name' => 'Sede Norte', 'is_active' => true]);

    $specialty = MedicalSpecialty::factory()->create(['name' => 'Pediatría', 'is_active' => true]);
    $doctorUser = User::factory()->create(['name' => 'Dr. Luis Mendoza']);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);

    $assistant = User::factory()->create([
        'active_role_id' => $assistanceRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branchMain->id,
    ]);
    $assistant->roles()->sync([$assistanceRole->id]);

    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $clinicNow = CarbonImmutable::now($clinicTimezone);
    $today = $clinicNow->toDateString();

    $patientOlder = User::factory()->create([
        'name' => 'Ana María Pérez Gómez',
        'active_role_id' => $patientRole->id,
        'created_at' => now()->subDays(3),
    ]);
    $patientOlder->roles()->sync([$patientRole->id]);
    UsersProfile::factory()->create([
        'user_id' => $patientOlder->id,
        'first_name' => 'Ana María',
        'last_name' => 'Pérez Gómez',
        'nacionality' => Nacionality::Venezuelan,
        'dni' => '18234567',
        'gender' => Gender::Female,
        'birth_date' => $clinicNow->subYears(34)->toDateString(),
    ]);

    $patientNewest = User::factory()->create([
        'name' => 'Mateo Alejandro Torres Silva',
        'active_role_id' => $patientRole->id,
        'created_at' => now(),
    ]);
    $patientNewest->roles()->sync([$patientRole->id]);
    UsersProfile::factory()->create([
        'user_id' => $patientNewest->id,
        'photo_path' => null,
        'first_name' => 'Mateo Alejandro',
        'last_name' => 'Torres Silva',
        'nacionality' => Nacionality::Venezuelan,
        'dni' => '29415803',
        'gender' => Gender::Male,
        'birth_date' => $clinicNow->subYears(12)->toDateString(),
        'state_id' => null,
        'municipality_id' => null,
        'address' => null,
    ]);

    PatientRelative::query()->create([
        'user_id' => $patientOlder->id,
        'relative_user_id' => $patientNewest->id,
        'relationship_type' => FamilyRelationshipType::Child,
        'management_mode' => RelativeManagementMode::MinorDependent,
        'delegation_status' => RelativeDelegationStatus::Active,
    ]);

    // 1. Confirmed today, not checked in
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientOlder->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branchMain->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'checked_in_at' => null,
        'arrival_order' => null,
    ]);

    // 2. Checked in with assigned turn (minor dependent with representative)
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientNewest->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branchMain->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::WaitingAttention->value,
        'checked_in_at' => now(),
        'arrival_order' => 1,
    ]);

    // 3. Completed with check-in and assigned turn
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientOlder->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branchMain->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::Completed->value,
        'checked_in_at' => now()->subHour(),
        'arrival_order' => 2,
    ]);

    // 4. Cancelled today (excluded from agenda KPIs, visible in history)
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientNewest->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branchMain->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::Cancelled->value,
        'cancelled_at' => now(),
        'checked_in_at' => null,
        'arrival_order' => null,
    ]);

    // 5. Pending online booking tomorrow with doctor unavailability
    $tomorrow = $clinicNow->addDay()->toDateString();
    NonWorkingDay::query()->create([
        'date' => $tomorrow,
        'title' => 'Congreso de Pediatría',
        'type' => NonWorkingDayType::MedicalVacation,
        'doctor_id' => $doctor->id,
        'is_recurring' => false,
    ]);
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientOlder->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branchMain->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $tomorrow,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
        'checked_in_at' => null,
        'arrival_order' => null,
    ]);

    // 6. Booking in another health center (excluded by facility scope)
    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientOlder->id,
        'health_center_id' => $otherCenter->id,
        'ambulatory_id' => $branchOther->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'checked_in_at' => now(),
        'arrival_order' => 3,
    ]);

    $this->actingAs($assistant)
        ->get('/dashboard/asistencial')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('asistencial/Dashboard')
            ->where('clinicToday', $today)
            ->where('facilityContext.healthCenterName', 'Centro Médico Metropolitano')
            ->where('facilityContext.branchName', 'Sede Central')
            ->where('kpis.todayTotal', 3)
            ->where('kpis.confirmedToday', 3)
            ->where('kpis.pendingArrivalToday', 1)
            ->where('kpis.onlinePendingCount', 1)
            ->where('kpis.assignedTurns', 2)
            ->where('kpis.pendingProfileDataCount', 2)
            ->where('kpis.attendees', 2)
            ->where('kpis.completedPatients', 1)
            ->has('agendaBookings', 3)
            ->where('agendaBookings.0.arrivalOrder', 1)
            ->where('agendaBookings.0.patientName', 'Mateo Torres')
            ->where('agendaBookings.0.isMinor', true)
            ->where('agendaBookings.0.representativeName', 'Ana Pérez')
            ->where('agendaBookings.0.representativeDocument', 'V-18234567')
            ->where('agendaBookings.0.profileCompletion', 69)
            ->where('agendaBookings.0.totalProfileFields', 13)
            ->where('agendaBookings.1.arrivalOrder', 2)
            ->where('agendaBookings.2.arrivalOrder', null)
            ->has('onlinePendingBookings', 1)
            ->where('onlinePendingBookings.0.doctorUnavailability.title', 'Congreso de Pediatría')
            ->has('historyBookings', 2)
            ->has('recentPatients', 2)
        );
});

it('atomically marks arrival and assigns sequential turn numbers with audit history', function (): void {
    $assistanceRole = Role::query()->firstOrCreate(
        ['slug' => 'asistencial'],
        ['name' => 'Personal Asistencial']
    );
    $module = Module::query()->firstOrCreate(
        ['name' => 'assistance-dashboard'],
        ['display_name' => 'Dashboard Personal Asistencial']
    );
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'assistance-dashboard.read'],
        ['name' => 'View', 'module' => 'assistance-dashboard']
    );
    $assistanceRole->modules()->syncWithoutDetaching([$module->id]);
    DB::table('roles_modules_permissions')->insertOrIgnore([
        'role_id' => $assistanceRole->id,
        'module_id' => $module->id,
        'permission_id' => $permission->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $specialty = MedicalSpecialty::factory()->create(['is_active' => true]);
    $doctor = Doctor::factory()->create(['user_id' => User::factory()->create()->id, 'is_active' => true]);

    $assistant = User::factory()->create([
        'active_role_id' => $assistanceRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $assistant->roles()->sync([$assistanceRole->id]);

    $today = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))->toDateString();

    $first = AppointmentBooking::factory()->create([
        'patient_user_id' => User::factory()->create()->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'checked_in_at' => null,
        'arrival_order' => null,
    ]);
    $second = AppointmentBooking::factory()->create([
        'patient_user_id' => User::factory()->create()->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => $today,
        'status' => AppointmentBookingStatus::Confirmed->value,
        'checked_in_at' => null,
        'arrival_order' => null,
    ]);

    $this->actingAs($assistant)
        ->post("/dashboard/asistencial/assistance-dashboard/bookings/{$first->id}/arrive-and-assign")
        ->assertRedirect();

    $first->refresh();
    expect($first->status)->toBe(AppointmentBookingStatus::WaitingAttention->value)
        ->and($first->checked_in_at)->not->toBeNull()
        ->and($first->arrival_order)->toBe(1)
        ->and($first->statusHistories()->where('event_type', 'arrived_and_turn_assigned')->exists())->toBeTrue();

    $this->actingAs($assistant)
        ->post("/dashboard/asistencial/assistance-dashboard/bookings/{$second->id}/arrive-and-assign")
        ->assertRedirect();

    $second->refresh();
    expect($second->arrival_order)->toBe(2);

    // Reject duplicate turn assignment
    $this->actingAs($assistant)
        ->post("/dashboard/asistencial/assistance-dashboard/bookings/{$first->id}/arrive-and-assign")
        ->assertSessionHasErrors('arrival_order');
});

it('redirects patients from the generic dashboard to their role-scoped dashboard', function (): void {
    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'first_name' => 'Ana',
        'last_name' => 'Pérez',
        'dni' => '12345678',
    ]);

    User::factory()->count(3)->create();

    $this->actingAs($patient)
        ->get('/dashboard')
        ->assertRedirect('/dashboard/paciente');
});

it('renders a custom role dashboard for roles with assigned modules', function (): void {
    $usersModule = Module::query()->firstOrCreate(
        ['name' => 'users'],
        ['display_name' => 'Usuarios']
    );
    $role = Role::query()->firstOrCreate(
        ['slug' => 'recepcionista'],
        ['name' => 'Recepcionista']
    );
    $role->modules()->sync([$usersModule->id]);

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect('/dashboard/recepcionista');

    $this->get('/dashboard/recepcionista')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboards/RoleDashboard')
            ->where('role.slug', 'recepcionista')
            ->where('stats.assignedModulesCount', 1)
        );
});

it('forbids the dashboard when the active role has no accessible modules', function (): void {
    $role = Role::query()->firstOrCreate(
        ['slug' => 'sin-modulos'],
        ['name' => 'Sin Módulos']
    );

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $this->actingAs($user)
        ->get('/dashboard/sin-modulos')
        ->assertForbidden();
});

it('limits the patient role default modules to doctor-directory, new-appointment, and patient-dashboard', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $moduleNames = $patientRole->modules()->orderBy('name')->pluck('name')->all();
    $permissionSlugs = $patientRole->modulePermissions()->orderBy('slug')->pluck('slug')->all();

    expect($moduleNames)->toBe(['doctor-directory', 'new-appointment', 'patient-dashboard'])
        ->and($permissionSlugs)->toBe([
            'doctor-directory.read',
            'new-appointment.create',
            'new-appointment.read',
            'patient-dashboard.read',
        ]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.hasFacilities', false)
            ->where('auth.accessibleModules', fn ($mods): bool => collect($mods)->sort()->values()->all() === ['doctor-directory', 'new-appointment', 'patient-dashboard'])
        );

    $this->get('/dashboard/paciente/doctor-directory')->assertOk();
    $this->get('/dashboard/paciente/new-appointment')->assertOk();
    $this->get('/dashboard/paciente/home-care')->assertForbidden();
});
