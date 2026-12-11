<?php

use App\Enums\ModuleType;
use App\Enums\NonWorkingDayType;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\NonWorkingDay;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function createRoleWithNewAppointmentPermissions(string $slug, string $name, array $permissionSlugs): Role
{
    $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
    $module = Module::query()->where('name', 'new-appointment')->firstOrFail();

    $role->modules()->syncWithoutDetaching([$module->id]);

    $permissionIds = Permission::query()
        ->whereIn('slug', $permissionSlugs)
        ->pluck('id');

    foreach ($permissionIds as $permissionId) {
        $exists = DB::table('roles_modules_permissions')
            ->where('role_id', $role->id)
            ->where('module_id', $module->id)
            ->where('permission_id', $permissionId)
            ->exists();

        if (! $exists) {
            DB::table('roles_modules_permissions')->insert([
                'role_id' => $role->id,
                'module_id' => $module->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    return $role;
}

/**
 * Create a complete linked chain: HealthCenter -> Ambulatory -> Specialty -> Doctor -> Schedule + Slots.
 *
 * @return array{
 *     center: HealthCenter,
 *     branch: Ambulatory,
 *     specialty: MedicalSpecialty,
 *     doctor: Doctor,
 *     schedule: AppointmentSchedule,
 *     openDate: string,
 *     holidayDate: string,
 *     fullDate: string,
 *     openSlot: AppointmentSlot,
 *     occupiedSlot: AppointmentSlot
 * }
 */
function createAppointmentPlanningChain(): array
{
    $center = HealthCenter::factory()->create(['name' => 'Centro Médico Integral', 'is_active' => true]);
    $branch = Ambulatory::factory()->create([
        'name' => 'Sucursal Chacao',
        'health_center_id' => $center->id,
        'is_active' => true,
    ]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología Clínica']);
    $branch->medicalSpecialties()->sync([$specialty->id]);

    $doctorUser = User::factory()->create(['name' => 'Dr. Alejandro Vargas']);
    $doctor = Doctor::query()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'MPPS-777001',
        'is_active' => true,
    ]);
    $doctor->specialties()->sync([$specialty->id]);
    $doctor->ambulatories()->sync([$branch->id]);

    $openDate = now()->addDays(2)->toDateString();
    $holidayDate = now()->addDays(3)->toDateString();
    $fullDate = now()->addDays(4)->toDateString();

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Cardiología Test',
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 204',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $openDate,
        'end_date' => $fullDate,
        'shift_preset' => ScheduleShiftPreset::FullDay,
        'start_time' => '08:00',
        'end_time' => '16:00',
        'break_start_time' => '12:00',
        'break_end_time' => '13:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    // Open day: 1 available public slot, 1 already booked slot, 1 private slot, 1 break block
    $openSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 204',
        'slot_date' => $openDate,
        'start_time' => '09:00',
        'end_time' => '09:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $occupiedSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 204',
        'slot_date' => $openDate,
        'start_time' => '09:30',
        'end_time' => '10:00',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    // Pre-existing booking occupying 09:30 on $openDate
    $otherPatient = User::factory()->create();
    AppointmentBooking::query()->create([
        'code' => 'CIT-TEST-OCC-1',
        'patient_user_id' => $otherPatient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'outpatient_center' => $branch->name,
        'outpatient_location' => $center->name,
        'medical_specialty_id' => $specialty->id,
        'specialty_name' => $specialty->name,
        'doctor_id' => $doctor->id,
        'appointment_slot_id' => $occupiedSlot->id,
        'doctor_name' => $doctorUser->name,
        'appointment_date' => $openDate,
        'appointment_time' => '09:30',
        'consultation_reason' => 'Cita previa existente',
        'status' => 'confirmed',
    ]);

    // Break & Private slots on $openDate (must never appear)
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'slot_date' => $openDate,
        'start_time' => '12:00',
        'end_time' => '13:00',
        'slot_type' => SlotType::Break,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'slot_date' => $openDate,
        'start_time' => '14:00',
        'end_time' => '14:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Private,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    // Holiday day with an otherwise available slot (must be excluded completely)
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'slot_date' => $holidayDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    NonWorkingDay::query()->create([
        'date' => $holidayDate,
        'title' => 'Feriado Nacional de Prueba',
        'type' => NonWorkingDayType::Holiday,
        'is_recurring' => false,
    ]);

    // Fully booked day (single slot already status=booked -> day must NOT appear)
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'slot_date' => $fullDate,
        'start_time' => '11:00',
        'end_time' => '11:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    return compact(
        'center',
        'branch',
        'specialty',
        'doctor',
        'schedule',
        'openDate',
        'holidayDate',
        'fullDate',
        'openSlot',
        'occupiedSlot',
    );
}

it('renders cascading health-center catalog without recentBookings and enforces active-role permissions', function (): void {
    $this->get('/new-appointment')->assertRedirect('/login');

    $module = Module::query()->where('name', 'new-appointment')->firstOrFail();
    expect($module->display_name)->toBe('Nueva Cita')
        ->and($module->type)->toBe(ModuleType::Registration);

    // Role without module access gets 403
    $restrictedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-citas'], ['name' => 'Sin Acceso Citas']);
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/new-appointment')
        ->assertForbidden();

    $chain = createAppointmentPlanningChain();

    // Role with only read permission can view the cascading wizard (no recentBookings) but cannot create
    $readOnlyRole = createRoleWithNewAppointmentPermissions('solo-lectura-citas', 'Solo Lectura Citas', ['new-appointment.read']);
    $readOnlyUser = User::factory()->create(['active_role_id' => $readOnlyRole->id]);
    $readOnlyUser->roles()->sync([$readOnlyRole->id]);

    $this->actingAs($readOnlyUser)
        ->get('/new-appointment?health_center_id='.$chain['center']->id.'&ambulatory_id='.$chain['branch']->id.'&medical_specialty_id='.$chain['specialty']->id.'&doctor_id='.$chain['doctor']->id)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('canCreate', false)
            ->has('healthCenters')
            ->has('branches')
            ->has('specialties')
            ->has('doctors')
            ->has('featuredReasons')
            ->missing('recentBookings')
            ->where('initialSelection.health_center_id', $chain['center']->id)
            ->where('initialSelection.ambulatory_id', $chain['branch']->id)
            ->where('initialSelection.medical_specialty_id', $chain['specialty']->id)
            ->where('initialSelection.doctor_id', $chain['doctor']->id)
        );

    $this->actingAs($readOnlyUser)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control de presión arterial',
        ])
        ->assertForbidden();
});

it('filters doctor availability excluding holidays, booked hours, breaks, private slots, and full days', function (): void {
    $chain = createAppointmentPlanningChain();

    $patientRole = createRoleWithNewAppointmentPermissions('asistencial', 'Personal Asistencial', ['new-appointment.read', 'new-appointment.create']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $month = substr($chain['openDate'], 0, 7);

    $response = $this->actingAs($patient)
        ->getJson('/new-appointment/availability?doctor_id='.$chain['doctor']->id.'&medical_specialty_id='.$chain['specialty']->id.'&month='.$month)
        ->assertOk();

    $days = $response->json('days');

    // Only $openDate should be present; holidayDate and fullDate must be omitted completely
    expect(array_keys($days))->toBe([$chain['openDate']])
        ->and($days[$chain['openDate']])->toHaveCount(1)
        ->and($days[$chain['openDate']][0]['value'])->toBe('09:00')
        ->and($days[$chain['openDate']][0]['slot_id'])->toBe($chain['openSlot']->id);
});

it('validates the full cascading chain, books an available slot, and prevents double-booking or holiday bookings', function (): void {
    $chain = createAppointmentPlanningChain();

    $otherCenter = HealthCenter::factory()->create(['name' => 'Otro Centro', 'is_active' => true]);

    $patientRole = createRoleWithNewAppointmentPermissions('asistencial', 'Personal Asistencial', ['new-appointment.read', 'new-appointment.create']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    // 1. Mismatched health center <-> branch rejected
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $otherCenter->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control médico general',
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    // 2. Booking on a holiday rejected
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_date' => $chain['holidayDate'],
            'appointment_time' => '10:00',
            'consultation_reason' => 'Control médico general',
        ])
        ->assertSessionHasErrors(['appointment_date']);

    // 3. Valid booking succeeds and marks slot booked
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control de presión arterial',
        ])
        ->assertRedirect('/new-appointment');

    $booking = AppointmentBooking::query()
        ->where('patient_user_id', $patient->id)
        ->firstOrFail();

    expect($booking->health_center_id)->toBe($chain['center']->id)
        ->and($booking->ambulatory_id)->toBe($chain['branch']->id)
        ->and($booking->medical_specialty_id)->toBe($chain['specialty']->id)
        ->and($booking->doctor_id)->toBe($chain['doctor']->id)
        ->and($booking->appointment_slot_id)->toBe($chain['openSlot']->id)
        ->and($booking->appointment_time)->toBe('09:00');

    expect($chain['openSlot']->fresh()->status)->toBe(SlotStatus::Booked);

    // 4. Attempting to double-book the exact same slot fails
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Intento duplicado',
        ])
        ->assertSessionHasErrors(['appointment_time']);
});

it('redirects users acting as paciente back to patient-dashboard after creating an appointment', function (): void {
    $chain = createAppointmentPlanningChain();

    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    // 1. Standard patient user
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control de presión arterial',
        ])
        ->assertRedirect(route('patient-dashboard.index'));

    // 2. Superuser currently acting as paciente must also follow active role redirection
    $extraSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => 'Consultorio 204',
        'slot_date' => $chain['openDate'],
        'start_time' => '10:30',
        'end_time' => '11:00',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $superuserActingAsPatient = User::factory()->superusuario()->create([
        'active_role_id' => $patientRole->id,
    ]);

    $this->actingAs($superuserActingAsPatient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $extraSlot->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '10:30',
            'consultation_reason' => 'Chequeo preventivo anual',
        ])
        ->assertRedirect(route('patient-dashboard.index'));
});
