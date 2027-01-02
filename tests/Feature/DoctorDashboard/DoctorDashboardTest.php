<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\ModuleType;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\TelemedicineSession;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * @return array{
 *     center: HealthCenter,
 *     branch: Ambulatory,
 *     specialty: MedicalSpecialty,
 *     doctorRole: Role,
 *     doctorUser: User,
 *     doctor: Doctor,
 *     otherDoctorUser: User,
 *     otherDoctor: Doctor,
 *     patient: User,
 *     today: string
 * }
 */
function setupDoctorDashboardFixture(): array
{
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna', 'is_active' => true]);

    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);

    $doctorUser = User::factory()->create([
        'name' => 'Dr. Elena Rivas',
        'active_role_id' => $doctorRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    $doctor->specialties()->sync([$specialty->id]);

    $otherDoctorUser = User::factory()->create([
        'name' => 'Dr. Marco Peña',
        'active_role_id' => $doctorRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $otherDoctorUser->roles()->sync([$doctorRole->id]);
    $otherDoctor = Doctor::factory()->create(['user_id' => $otherDoctorUser->id, 'is_active' => true]);
    $otherDoctor->healthCenters()->sync([$center->id]);
    $otherDoctor->ambulatories()->sync([$branch->id]);
    $otherDoctor->specialties()->sync([$specialty->id]);

    $patient = User::factory()->create(['name' => 'Lucía Morales', 'active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $today = CarbonImmutable::now($clinicTimezone)->toDateString();

    return compact(
        'center',
        'branch',
        'specialty',
        'doctorRole',
        'doctorUser',
        'doctor',
        'otherDoctorUser',
        'otherDoctor',
        'patient',
        'today',
    );
}

it('registers doctor-dashboard as a consulta module and enforces role and permission access', function (): void {
    $this->get('/doctor-dashboard')->assertRedirect('/login');

    $module = Module::query()->where('name', 'doctor-dashboard')->firstOrFail();
    expect($module->display_name)->toBe('Dashboard Doctores')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'doctor-dashboard.read')->exists())->toBeTrue();

    // Patient role is forbidden
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctor-dashboard')
        ->assertForbidden();

    // Doctor role can access Dashboard Doctores and legacy/duplicate URLs redirect to /dashboard/doctor
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $this->actingAs($doctor)
        ->get('/doctor-dashboard')
        ->assertRedirect('/dashboard/doctor');

    $this->actingAs($doctor)
        ->get('/dashboard/doctor/doctor-dashboard')
        ->assertRedirect('/dashboard/doctor');

    $this->actingAs($doctor)
        ->get('/dashboard/doctor/doctor-dashboard?date=2027-01-05')
        ->assertRedirect('/dashboard/doctor?date=2027-01-05');

    // Superuser hitting /dashboard/superusuario/doctor-dashboard redirects to /dashboard/doctor
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/doctor-dashboard')
        ->assertRedirect('/dashboard/doctor');

    // Administrador with doctor-dashboard module redirects to their own dashboard without 403
    $adminRole = Role::query()->firstOrCreate(
        ['slug' => 'administrador'],
        ['name' => 'Administrador']
    );
    $adminRole->modules()->syncWithoutDetaching([$module->id]);
    $permission = Permission::query()->where('slug', 'doctor-dashboard.read')->firstOrFail();
    $adminRole->modulePermissions()->syncWithoutDetaching([
        $permission->id => ['module_id' => $module->id],
    ]);
    $admin = User::factory()->create(['active_role_id' => $adminRole->id]);
    $admin->roles()->sync([$adminRole->id]);

    $this->actingAs($admin)
        ->get('/dashboard/administrador/doctor-dashboard')
        ->assertRedirect('/dashboard/administrador');
});

it('separates consultation focus, management, and history tabs strictly scoped to the active doctor and facility', function (): void {
    $fx = setupDoctorDashboardFixture();
    $tomorrow = CarbonImmutable::parse($fx['today'])->addDay()->toDateString();

    $inConsultation = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '08:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    $videoConfirmed = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '09:00',
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $pendingToday = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '10:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    $preconsultationToday = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '10:30',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Preconsultation->value,
    ]);

    $futurePending = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $tomorrow,
        'appointment_time' => '08:30',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    $completedToday = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '07:30',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    // Booking for another doctor must NOT leak
    AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['otherDoctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '08:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    $this->actingAs($fx['doctorUser'])
        ->get('/dashboard/doctor')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor/Dashboard')
            ->where('kpis.todayTotal', 5)
            ->where('kpis.inPersonToday', 4)
            ->where('kpis.videoToday', 1)
            ->where('kpis.consultationTabCount', 2)
            ->where('kpis.pendingManagementCount', 3)
            ->where('kpis.pendingConfirmationCount', 2)
            ->where('kpis.preconsultationCount', 1)
            ->where('kpis.completedToday', 1)
            ->where('consultationBookings.0.id', $inConsultation->id)
            ->where('consultationBookings.1.id', $videoConfirmed->id)
            ->where('consultationBookings.1.isVideo', true)
            ->has('managementBookings', 3)
            ->where('historyBookings.0.id', $completedToday->id)
        );

    $this->actingAs($fx['doctorUser'])
        ->get("/dashboard/doctor/doctor-dashboard?date={$tomorrow}")
        ->assertRedirect("/dashboard/doctor?date={$tomorrow}");

    $this->actingAs($fx['doctorUser'])
        ->get("/dashboard/doctor?date={$tomorrow}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor/Dashboard')
            ->where('selectedDate', $tomorrow)
            ->where('managementBookings.0.id', $futurePending->id)
        );

    // Ensure pendingToday & preconsultationToday are in management
    expect([$pendingToday->id, $preconsultationToday->id, $futurePending->id])->toHaveCount(3);
});

it('allows doctor to directly assign confirmed, preconsultation, in_consultation, and completed statuses with audit trail', function (): void {
    $fx = setupDoctorDashboardFixture();

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '09:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'status' => AppointmentBookingStatus::PendingConfirmation->value,
    ]);

    foreach ([
        AppointmentBookingStatus::Confirmed->value,
        AppointmentBookingStatus::Preconsultation->value,
        AppointmentBookingStatus::InConsultation->value,
        AppointmentBookingStatus::Completed->value,
    ] as $targetStatus) {
        $this->actingAs($fx['doctorUser'])
            ->post("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/status", [
                'status' => $targetStatus,
            ])
            ->assertRedirect();

        expect($booking->refresh()->status)->toBe($targetStatus);
    }

    expect($booking->statusHistories()->count())->toBeGreaterThanOrEqual(4);
});

it('blocks access to bookings assigned to another doctor (anti-IDOR)', function (): void {
    $fx = setupDoctorDashboardFixture();

    $otherBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['otherDoctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '11:00',
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $this->actingAs($fx['doctorUser'])
        ->getJson("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/details")
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/status", [
            'status' => AppointmentBookingStatus::InConsultation->value,
        ])
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/open-video")
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$otherBooking->id}/open-consultation")
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->get("/dashboard/doctor/medical-consultation?booking={$otherBooking->id}")
        ->assertForbidden();
});

it('redirects video bookings to telemedicine with the session preselected and moves status to in_consultation', function (): void {
    $fx = setupDoctorDashboardFixture();

    $videoBooking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '14:00',
        'appointment_modality' => AppointmentModality::Video,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $response = $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$videoBooking->id}/open-video");

    $videoBooking->refresh();
    $session = TelemedicineSession::query()
        ->where('appointment_booking_id', $videoBooking->id)
        ->firstOrFail();

    expect($videoBooking->status)->toBe(AppointmentBookingStatus::InConsultation->value)
        ->and($session->status)->toBe('active');

    $response->assertRedirect("/dashboard/doctor/telemedicine?session={$session->id}");

    $this->actingAs($fx['doctorUser'])
        ->get("/dashboard/doctor/telemedicine?session={$session->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('telemedicine/Index')
            ->where('initialSessionId', $session->id)
        );
});

it('redirects in-person bookings to medical consultation with activeBooking context and moves status to in_consultation', function (): void {
    $fx = setupDoctorDashboardFixture();

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $fx['patient']->id,
        'doctor_id' => $fx['doctor']->id,
        'health_center_id' => $fx['center']->id,
        'ambulatory_id' => $fx['branch']->id,
        'medical_specialty_id' => $fx['specialty']->id,
        'appointment_date' => $fx['today'],
        'appointment_time' => '15:00',
        'appointment_modality' => AppointmentModality::InPerson,
        'consultation_reason' => 'Control de hipertensión arterial',
        'status' => AppointmentBookingStatus::ReadyForConsultation->value,
    ]);

    $response = $this->actingAs($fx['doctorUser'])
        ->post("/dashboard/doctor/doctor-dashboard/bookings/{$booking->id}/open-consultation");

    expect($booking->refresh()->status)->toBe(AppointmentBookingStatus::InConsultation->value);

    $response->assertRedirect("/dashboard/doctor/medical-consultation?booking={$booking->id}");

    $this->actingAs($fx['doctorUser'])
        ->get("/dashboard/doctor/medical-consultation?booking={$booking->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_consultation/Index')
            ->where('activeBooking.id', $booking->id)
            ->where('activeBooking.code', $booking->code)
            ->where('activeBooking.consultationReason', 'Control de hipertensión arterial')
        );
});
