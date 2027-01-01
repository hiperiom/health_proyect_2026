<?php

use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\FamilyRelationshipType;
use App\Enums\ModuleType;
use App\Enums\NonWorkingDayType;
use App\Enums\RelativeDelegationReason;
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
use App\Models\NonWorkingDay;
use App\Models\PatientDocument;
use App\Models\PatientRelative;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    app(SystemParameterServiceInterface::class)->forgetCache();
});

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
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    $doctor->branchSpecialtyAssignments()->firstOrCreate([
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
    ]);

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
    $daySummaries = $response->json('day_summaries');

    // Only $openDate should be present; holidayDate and fullDate must be omitted completely
    expect(array_keys($days))->toBe([$chain['openDate']])
        ->and($days[$chain['openDate']])->toHaveCount(1)
        ->and($days[$chain['openDate']][0]['value'])->toBe('09:00')
        ->and($days[$chain['openDate']][0]['slot_id'])->toBe($chain['openSlot']->id)
        ->and(array_keys($daySummaries))->toBe([$chain['openDate']])
        ->and($daySummaries[$chain['openDate']]['max_patients'])->toBe(2)
        ->and($daySummaries[$chain['openDate']]['booked_count'])->toBe(1)
        ->and($daySummaries[$chain['openDate']]['available_spots'])->toBe(1);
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
    $otherPatient = User::factory()->create(['active_role_id' => $patient->active_role_id]);
    $otherPatient->roles()->attach($patient->active_role_id);

    $this->actingAs($otherPatient)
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

it('preselects appointment modality from query params, filters availability by modality, and books numbered arrival-order turns', function (): void {
    $chain = createAppointmentPlanningChain();
    $role = createRoleWithNewAppointmentPermissions('paciente-modalidad', 'Paciente Modalidad', ['new-appointment.read', 'new-appointment.create']);
    $patient = User::factory()->create(['active_role_id' => $role->id]);
    $patient->roles()->sync([$role->id]);

    // Add a Video turn (#2) and a Laboratory turn (#3) on the openDate alongside the default InPerson openSlot (#1)
    $chain['openSlot']->update([
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
    ]);

    $videoSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => 'Sala Virtual 1',
        'slot_date' => $chain['openDate'],
        'start_time' => '11:00',
        'end_time' => '11:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::Video,
        'queue_number' => 2,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $labSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => 'Lab Central',
        'slot_date' => $chain['openDate'],
        'start_time' => '11:30',
        'end_time' => '12:00',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::Laboratory,
        'queue_number' => 3,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    // 1. Preselected appointment_type query param flows into initialSelection.appointment_modality
    $this->actingAs($patient)
        ->get('/new-appointment?appointment_type=video')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('initialSelection.appointment_modality', AppointmentModality::Video->value)
            ->has('availableModalities', 3)
        );

    // 2. Availability endpoint filters strictly by modality and returns queue_number + shift_label
    $videoAvail = $this->actingAs($patient)
        ->getJson("/new-appointment/availability?doctor_id={$chain['doctor']->id}&medical_specialty_id={$chain['specialty']->id}&appointment_modality=video")
        ->assertOk();

    $videoDaySlots = $videoAvail->json("days.{$chain['openDate']}");
    expect($videoDaySlots)->toHaveCount(1)
        ->and($videoDaySlots[0]['slot_id'])->toBe($videoSlot->id)
        ->and($videoDaySlots[0]['queue_number'])->toBe(2)
        ->and($videoDaySlots[0]['label'])->toBe('Turno #2')
        ->and($videoDaySlots[0]['appointment_modality'])->toBe(AppointmentModality::Video->value);

    // 3. Attempting to book the video slot with laboratory modality is rejected
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $videoSlot->id,
            'appointment_modality' => AppointmentModality::Laboratory->value,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '11:00',
            'consultation_reason' => 'Entrega de resultados',
        ])
        ->assertSessionHasErrors('appointment_time');

    // 4. Booking the laboratory slot with matching modality stores appointment_modality and queue_number
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $labSlot->id,
            'appointment_modality' => AppointmentModality::Laboratory->value,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '11:30',
            'consultation_reason' => 'Entrega de exámenes de sangre',
        ])
        ->assertRedirect();

    $booking = AppointmentBooking::query()->where('appointment_slot_id', $labSlot->id)->firstOrFail();
    expect($booking->appointment_modality)->toBe(AppointmentModality::Laboratory)
        ->and($booking->queue_number)->toBe(3);
});

it('hides days once planned daily patient maximum is reached, supports date-only booking by arrival order, and blocks exceeding capacity', function (): void {
    $center = HealthCenter::factory()->create(['name' => 'Centro Cupos', 'is_active' => true]);
    $branch = Ambulatory::factory()->create([
        'name' => 'Sucursal Cupos',
        'health_center_id' => $center->id,
        'is_active' => true,
    ]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna Cupos']);
    $branch->medicalSpecialties()->sync([$specialty->id]);

    $doctorUser = User::factory()->create(['name' => 'Dra. Laura Cap']);
    $doctor = Doctor::query()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'MPPS-888111',
        'is_active' => true,
    ]);
    $doctor->specialties()->sync([$specialty->id]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    $doctor->branchSpecialtyAssignments()->firstOrCreate([
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
    ]);

    $targetDate = now()->addDays(5)->toDateString();

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Tope 2 Pacientes',
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $targetDate,
        'end_date' => $targetDate,
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'patients_per_hour' => 1,
        'visibility' => SlotVisibility::Public,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    $slotOne = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $targetDate,
        'start_time' => '08:00',
        'end_time' => '09:00',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $slotTwo = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $targetDate,
        'start_time' => '09:00',
        'end_time' => '10:00',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 2,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $role = createRoleWithNewAppointmentPermissions('paciente-cupos', 'Paciente Cupos', ['new-appointment.read', 'new-appointment.create']);
    $patientOne = User::factory()->create(['active_role_id' => $role->id]);
    $patientOne->roles()->sync([$role->id]);
    $patientTwo = User::factory()->create(['active_role_id' => $role->id]);
    $patientTwo->roles()->sync([$role->id]);
    $patientThree = User::factory()->create(['active_role_id' => $role->id]);
    $patientThree->roles()->sync([$role->id]);

    $month = substr($targetDate, 0, 7);

    // Initially 2 of 2 spots are available
    $initialAvail = $this->actingAs($patientOne)
        ->getJson("/new-appointment/availability?doctor_id={$doctor->id}&medical_specialty_id={$specialty->id}&appointment_modality=in_person&month={$month}")
        ->assertOk();

    expect($initialAvail->json("day_summaries.{$targetDate}.max_patients"))->toBe(2)
        ->and($initialAvail->json("day_summaries.{$targetDate}.booked_count"))->toBe(0)
        ->and($initialAvail->json("day_summaries.{$targetDate}.available_spots"))->toBe(2);

    // 1st booking by date only (no slot_id / time) auto-assigns Turno #1
    $this->actingAs($patientOne)
        ->post('/new-appointment', [
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'appointment_date' => $targetDate,
            'consultation_reason' => 'Primer control',
        ])
        ->assertRedirect();

    $firstBooking = AppointmentBooking::query()->where('patient_user_id', $patientOne->id)->firstOrFail();
    expect($firstBooking->appointment_slot_id)->toBe($slotOne->id)
        ->and($firstBooking->queue_number)->toBe(1);

    // After 1st booking, 1 of 2 spots remains
    $midAvail = $this->actingAs($patientTwo)
        ->getJson("/new-appointment/availability?doctor_id={$doctor->id}&medical_specialty_id={$specialty->id}&appointment_modality=in_person&month={$month}")
        ->assertOk();

    expect($midAvail->json("day_summaries.{$targetDate}.max_patients"))->toBe(2)
        ->and($midAvail->json("day_summaries.{$targetDate}.booked_count"))->toBe(1)
        ->and($midAvail->json("day_summaries.{$targetDate}.available_spots"))->toBe(1);

    // 2nd booking auto-assigns Turno #2
    $this->actingAs($patientTwo)
        ->post('/new-appointment', [
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'appointment_date' => $targetDate,
            'consultation_reason' => 'Segundo control',
        ])
        ->assertRedirect();

    $secondBooking = AppointmentBooking::query()->where('patient_user_id', $patientTwo->id)->firstOrFail();
    expect($secondBooking->appointment_slot_id)->toBe($slotTwo->id)
        ->and($secondBooking->queue_number)->toBe(2);

    // Once planned daily maximum (2) is reached, the day disappears completely from days & day_summaries
    $fullAvail = $this->actingAs($patientThree)
        ->getJson("/new-appointment/availability?doctor_id={$doctor->id}&medical_specialty_id={$specialty->id}&appointment_modality=in_person&month={$month}")
        ->assertOk();

    expect($fullAvail->json("days.{$targetDate}"))->toBeNull()
        ->and($fullAvail->json("day_summaries.{$targetDate}"))->toBeNull();

    // Attempting a 3rd booking for that date must fail on appointment_date and never create a 3rd record
    $this->actingAs($patientThree)
        ->post('/new-appointment', [
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'appointment_date' => $targetDate,
            'consultation_reason' => 'Intento excediendo máximo',
        ])
        ->assertSessionHasErrors('appointment_date');

    expect(
        AppointmentBooking::query()
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', $targetDate)
            ->count()
    )->toBe(2);
});

it('returns distinct consultation reasons per medical specialty in the registration catalog', function (): void {
    $center = HealthCenter::factory()->create(['name' => 'Centro Catálogo', 'is_active' => true]);
    $branch = Ambulatory::factory()->create([
        'name' => 'Sucursal Catálogo',
        'health_center_id' => $center->id,
        'is_active' => true,
    ]);

    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $pediatrics = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);
    $dermatology = MedicalSpecialty::factory()->create(['name' => 'Dermatología']);
    $branch->medicalSpecialties()->sync([$cardiology->id, $pediatrics->id, $dermatology->id]);

    $openDate = now()->addDays(2)->toDateString();

    foreach ([$cardiology, $pediatrics, $dermatology] as $idx => $spec) {
        $docUser = User::factory()->create(['name' => "Dr. Catálogo {$idx}"]);
        $doc = Doctor::factory()->create([
            'user_id' => $docUser->id,
            'is_active' => true,
        ]);
        $doc->specialties()->sync([$spec->id]);
        $doc->healthCenters()->sync([$center->id]);
        $doc->ambulatories()->sync([$branch->id]);
        $doc->branchSpecialtyAssignments()->firstOrCreate([
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $spec->id,
        ]);

        $schedule = AppointmentSchedule::query()->create([
            'name' => "Agenda {$spec->name}",
            'medical_specialty_id' => $spec->id,
            'doctor_id' => $doc->id,
            'consulting_room' => 'Consultorio 10'.($idx + 1),
            'period_type' => SchedulePeriod::Weekly,
            'start_date' => $openDate,
            'end_date' => $openDate,
            'shift_preset' => ScheduleShiftPreset::FullDay,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public,
            'appointment_modality' => AppointmentModality::InPerson,
            'work_days' => [1, 2, 3, 4, 5, 6, 7],
            'is_active' => true,
        ]);

        AppointmentSlot::query()->create([
            'appointment_schedule_id' => $schedule->id,
            'medical_specialty_id' => $spec->id,
            'doctor_id' => $doc->id,
            'consulting_room' => 'Consultorio 10'.($idx + 1),
            'slot_date' => $openDate,
            'start_time' => '08:30',
            'end_time' => '09:00',
            'slot_type' => SlotType::Attention,
            'appointment_modality' => AppointmentModality::InPerson,
            'queue_number' => 1,
            'visibility' => SlotVisibility::Public,
            'capacity' => 1,
            'status' => SlotStatus::Available,
        ]);
    }

    $role = createRoleWithNewAppointmentPermissions('paciente-motivos', 'Paciente Motivos', ['new-appointment.read']);
    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $this->actingAs($user)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->has('specialties')
            ->where('specialties', function ($specialties) use ($cardiology, $pediatrics, $dermatology): bool {
                $byId = collect($specialties)->keyBy('id');

                $cardioReasons = $byId[$cardiology->id]['consultation_reasons'] ?? [];
                $pedsReasons = $byId[$pediatrics->id]['consultation_reasons'] ?? [];
                $dermReasons = $byId[$dermatology->id]['consultation_reasons'] ?? [];

                return in_array('Dolor en el pecho o palpitaciones', $cardioReasons, true)
                    && ! in_array('Control de niño sano y crecimiento', $cardioReasons, true)
                    && in_array('Control de niño sano y crecimiento', $pedsReasons, true)
                    && ! in_array('Dolor en el pecho o palpitaciones', $pedsReasons, true)
                    && in_array('Acné o imperfecciones de la piel', $dermReasons, true)
                    && $cardioReasons !== $pedsReasons
                    && $pedsReasons !== $dermReasons;
            })
        );
});

it('exposes five-star rating metrics on doctors in the registration catalog', function (): void {
    $chain = createAppointmentPlanningChain();
    $chain['doctor']->update([
        'rating_average' => 4.85,
        'rating_count' => 31,
    ]);

    $role = createRoleWithNewAppointmentPermissions('paciente-rating', 'Paciente Rating', ['new-appointment.read']);
    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $this->actingAs($user)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->has('doctors')
            ->where('doctors', function ($doctors) use ($chain): bool {
                $doc = collect($doctors)->firstWhere('id', $chain['doctor']->id);

                return is_array($doc)
                    && (float) ($doc['rating'] ?? 0) === 4.9
                    && (int) ($doc['rating_count'] ?? 0) === 31;
            })
        );
});

it('hides specialties without available doctors and hides doctors without an active agenda with available days', function (): void {
    $center = HealthCenter::factory()->create(['name' => 'Centro Filtro Agendas', 'is_active' => true]);
    $branch = Ambulatory::factory()->create([
        'name' => 'Sucursal Filtro Agendas',
        'health_center_id' => $center->id,
        'is_active' => true,
    ]);

    $openSpecialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología Disponible']);
    $unscheduledSpecialty = MedicalSpecialty::factory()->create(['name' => 'Neurología Sin Agenda']);
    $emptySpecialty = MedicalSpecialty::factory()->create(['name' => 'Oftalmología Sin Médicos']);
    $inactiveAgendaSpecialty = MedicalSpecialty::factory()->create(['name' => 'Dermatología Agenda Inactiva']);
    $holidayOnlySpecialty = MedicalSpecialty::factory()->create(['name' => 'Pediatría Solo Feriado']);

    $branch->medicalSpecialties()->sync([
        $openSpecialty->id,
        $unscheduledSpecialty->id,
        $emptySpecialty->id,
        $inactiveAgendaSpecialty->id,
        $holidayOnlySpecialty->id,
    ]);

    $openDate = now()->addDays(2)->toDateString();
    $holidayDate = now()->addDays(4)->toDateString();

    NonWorkingDay::query()->create([
        'date' => $holidayDate,
        'title' => 'Feriado Nacional Test',
        'type' => NonWorkingDayType::Holiday,
        'is_recurring' => false,
    ]);

    // 1. Doctor with 2 specialties: only $openSpecialty has an active schedule with an open future day
    $availableDoctor = Doctor::factory()->create([
        'user_id' => User::factory()->create(['name' => 'Dr. Con Agenda Activa'])->id,
        'is_active' => true,
    ]);
    $availableDoctor->specialties()->sync([$openSpecialty->id, $unscheduledSpecialty->id]);
    $availableDoctor->healthCenters()->sync([$center->id]);
    $availableDoctor->ambulatories()->sync([$branch->id]);
    foreach ([$openSpecialty->id, $unscheduledSpecialty->id] as $specialtyId) {
        $availableDoctor->branchSpecialtyAssignments()->firstOrCreate([
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialtyId,
        ]);
    }

    $activeSchedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Activa Cardiología',
        'medical_specialty_id' => $openSpecialty->id,
        'doctor_id' => $availableDoctor->id,
        'consulting_room' => 'Consultorio 101',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $openDate,
        'end_date' => $openDate,
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'appointment_modality' => AppointmentModality::InPerson,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $activeSchedule->id,
        'medical_specialty_id' => $openSpecialty->id,
        'doctor_id' => $availableDoctor->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $openDate,
        'start_time' => '09:00',
        'end_time' => '09:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    // 2. Doctor without any schedule
    $doctorNoSchedule = Doctor::factory()->create([
        'user_id' => User::factory()->create(['name' => 'Dr. Sin Agenda'])->id,
        'is_active' => true,
    ]);
    $doctorNoSchedule->specialties()->sync([$unscheduledSpecialty->id]);
    $doctorNoSchedule->healthCenters()->sync([$center->id]);
    $doctorNoSchedule->ambulatories()->sync([$branch->id]);
    $doctorNoSchedule->branchSpecialtyAssignments()->firstOrCreate([
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $unscheduledSpecialty->id,
    ]);

    // 3. Doctor with only an inactive schedule
    $doctorInactiveSchedule = Doctor::factory()->create([
        'user_id' => User::factory()->create(['name' => 'Dr. Agenda Inactiva'])->id,
        'is_active' => true,
    ]);
    $doctorInactiveSchedule->specialties()->sync([$inactiveAgendaSpecialty->id]);
    $doctorInactiveSchedule->healthCenters()->sync([$center->id]);
    $doctorInactiveSchedule->ambulatories()->sync([$branch->id]);
    $doctorInactiveSchedule->branchSpecialtyAssignments()->firstOrCreate([
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $inactiveAgendaSpecialty->id,
    ]);

    $inactiveSchedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Inactiva',
        'medical_specialty_id' => $inactiveAgendaSpecialty->id,
        'doctor_id' => $doctorInactiveSchedule->id,
        'consulting_room' => 'Consultorio 102',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $openDate,
        'end_date' => $openDate,
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'appointment_modality' => AppointmentModality::InPerson,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => false,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $inactiveSchedule->id,
        'medical_specialty_id' => $inactiveAgendaSpecialty->id,
        'doctor_id' => $doctorInactiveSchedule->id,
        'consulting_room' => 'Consultorio 102',
        'slot_date' => $openDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    // 4. Doctor whose only future slot falls on a NonWorkingDay (holiday)
    $doctorHolidayOnly = Doctor::factory()->create([
        'user_id' => User::factory()->create(['name' => 'Dr. Solo Feriado'])->id,
        'is_active' => true,
    ]);
    $doctorHolidayOnly->specialties()->sync([$holidayOnlySpecialty->id]);
    $doctorHolidayOnly->healthCenters()->sync([$center->id]);
    $doctorHolidayOnly->ambulatories()->sync([$branch->id]);
    $doctorHolidayOnly->branchSpecialtyAssignments()->firstOrCreate([
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $holidayOnlySpecialty->id,
    ]);

    $holidaySchedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Feriado',
        'medical_specialty_id' => $holidayOnlySpecialty->id,
        'doctor_id' => $doctorHolidayOnly->id,
        'consulting_room' => 'Consultorio 103',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $holidayDate,
        'end_date' => $holidayDate,
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'appointment_modality' => AppointmentModality::InPerson,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $holidaySchedule->id,
        'medical_specialty_id' => $holidayOnlySpecialty->id,
        'doctor_id' => $doctorHolidayOnly->id,
        'consulting_room' => 'Consultorio 103',
        'slot_date' => $holidayDate,
        'start_time' => '11:00',
        'end_time' => '11:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $role = createRoleWithNewAppointmentPermissions('paciente-filtro', 'Paciente Filtro', ['new-appointment.read']);
    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $this->actingAs($user)
        ->get('/new-appointment?appointment_type=in_person')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('specialties', function ($specialties) use ($openSpecialty): bool {
                $ids = collect($specialties)->pluck('id')->all();

                return $ids === [$openSpecialty->id];
            })
            ->where('doctors', function ($doctors) use ($availableDoctor, $openSpecialty): bool {
                $ids = collect($doctors)->pluck('id')->all();
                $doc = collect($doctors)->firstWhere('id', $availableDoctor->id);

                return $ids === [$availableDoctor->id]
                    && is_array($doc)
                    && ($doc['specialty_ids'] ?? []) === [$openSpecialty->id];
            })
        );

    // Modality with no open agendas hides both doctors and specialties cleanly
    $this->actingAs($user)
        ->get('/new-appointment?appointment_type=video')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('specialties', [])
            ->where('doctors', [])
        );
});

it('excludes deactivated specialties from appointment catalog, availability, and booking creation', function (): void {
    $chain = createAppointmentPlanningChain();
    $center = $chain['center'];
    $branch = $chain['branch'];
    $specialty = $chain['specialty'];
    $doctor = $chain['doctor'];
    $targetDate = $chain['openDate'];
    $month = substr($targetDate, 0, 7);

    $specialty->update(['is_active' => false]);

    $role = createRoleWithNewAppointmentPermissions('paciente-spec-inactiva', 'Paciente Inactiva', [
        'new-appointment.read',
        'new-appointment.create',
    ]);
    $patient = User::factory()->create(['active_role_id' => $role->id]);
    $patient->roles()->sync([$role->id]);

    $this->actingAs($patient)
        ->get('/new-appointment?appointment_type=in_person')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('specialties', [])
            ->where('doctors', [])
            ->where('branches', function ($branches) use ($branch, $specialty): bool {
                $targetBranch = collect($branches)->firstWhere('id', $branch->id);

                return is_array($targetBranch)
                    && ! in_array($specialty->id, $targetBranch['specialty_ids'] ?? [], true);
            })
        );

    $availability = $this->actingAs($patient)
        ->getJson("/new-appointment/availability?doctor_id={$doctor->id}&medical_specialty_id={$specialty->id}&appointment_modality=in_person&month={$month}")
        ->assertOk();

    expect($availability->json('first_available_date'))->toBeNull()
        ->and($availability->json('days'))->toBe([]);

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'appointment_date' => $targetDate,
            'consultation_reason' => 'Intento con especialidad inactiva',
        ])
        ->assertSessionHasErrors('medical_specialty_id');

    expect(
        AppointmentBooking::query()
            ->where('patient_user_id', $patient->id)
            ->count()
    )->toBe(0);
});

it('stores up to 3 pdf reports with description and date on private storage when booking an appointment', function (): void {
    Storage::fake('local');

    $chain = createAppointmentPlanningChain();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $pdfOne = UploadedFile::fake()->create('hematologia.pdf', 1024, 'application/pdf');
    $pdfTwo = UploadedFile::fake()->create('ecocardiograma.pdf', 2048, 'application/pdf');
    $pdfThree = UploadedFile::fake()->create('perfil-lipidico.pdf', 512, 'application/pdf');

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Revisión de resultados de laboratorio',
            'documents' => [
                [
                    'description' => 'Hematología completa',
                    'document_date' => now()->subDays(5)->toDateString(),
                    'file' => $pdfOne,
                ],
                [
                    'description' => 'Ecocardiograma transtorácico',
                    'document_date' => now()->subDays(2)->toDateString(),
                    'file' => $pdfTwo,
                ],
                [
                    'description' => 'Perfil lipídico en ayunas',
                    'document_date' => now()->toDateString(),
                    'file' => $pdfThree,
                ],
            ],
        ])
        ->assertRedirect(route('patient-dashboard.index'));

    $booking = AppointmentBooking::query()
        ->where('patient_user_id', $patient->id)
        ->firstOrFail();

    $documents = PatientDocument::query()
        ->where('patient_user_id', $patient->id)
        ->where('appointment_booking_id', $booking->id)
        ->orderBy('id')
        ->get();

    expect($documents)->toHaveCount(3)
        ->and($documents[0]->description)->toBe('Hematología completa')
        ->and($documents[0]->disk)->toBe('local')
        ->and($documents[1]->description)->toBe('Ecocardiograma transtorácico')
        ->and($documents[2]->description)->toBe('Perfil lipídico en ayunas');

    foreach ($documents as $doc) {
        Storage::disk('local')->assertExists($doc->stored_path);
    }
});

it('rejects booking when more than 3 pdf documents, files over 5 mb, non-pdf files, or future dates are submitted', function (): void {
    Storage::fake('local');

    $chain = createAppointmentPlanningChain();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    // 1. More than 3 documents rejected
    $fourDocs = [];
    for ($i = 0; $i < 4; $i++) {
        $fourDocs[] = [
            'description' => "Informe clínico {$i}",
            'document_date' => now()->toDateString(),
            'file' => UploadedFile::fake()->create("informe-{$i}.pdf", 256, 'application/pdf'),
        ];
    }

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control médico general',
            'documents' => $fourDocs,
        ])
        ->assertSessionHasErrors('documents');

    // 2. File > 5 MB, non-PDF file, missing description, and future date rejected
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control médico general',
            'documents' => [
                [
                    'description' => '',
                    'document_date' => now()->addDay()->toDateString(),
                    'file' => UploadedFile::fake()->create('pesado.pdf', 5200, 'application/pdf'),
                ],
                [
                    'description' => 'Foto no permitida',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('foto.jpg', 200, 'image/jpeg'),
                ],
            ],
        ])
        ->assertSessionHasErrors([
            'documents.0.description',
            'documents.0.document_date',
            'documents.0.file',
            'documents.1.file',
        ]);

    expect(PatientDocument::query()->where('patient_user_id', $patient->id)->count())->toBe(0);
});

it('enforces the configurable max file size from system parameters in new-appointment', function (): void {
    Storage::fake('local');
    app(SystemParameterServiceInterface::class)->forgetCache();

    $chain = createAppointmentPlanningChain();

    $superRole = Role::query()->firstOrCreate(['slug' => Role::SUPERUSER_SLUG], ['name' => 'Superusuario']);
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    // 1. Lower the limit to 2 MB via system parameters
    $this->actingAs($superuser)
        ->patch('/system-parameters', [
            'app_name' => 'MedicalApp',
            'appointment_max_file_size_mb' => 2,
        ])
        ->assertRedirect();

    $this->actingAs($patient)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('maxDocumentFileSizeMb', 2)
        );

    // 2500 KB (> 2 MB) must now be rejected even though it was below the old 5 MB default
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control médico general',
            'documents' => [
                [
                    'description' => 'Informe intermedio',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('intermedio.pdf', 2500, 'application/pdf'),
                ],
            ],
        ])
        ->assertSessionHasErrors('documents.0.file');

    // 2. Raise the limit to 8 MB via system parameters
    $this->actingAs($superuser)
        ->patch('/system-parameters', [
            'app_name' => 'MedicalApp',
            'appointment_max_file_size_mb' => 8,
        ])
        ->assertRedirect();

    $this->actingAs($patient)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('maxDocumentFileSizeMb', 8)
        );

    // 6000 KB (< 8 MB) is now accepted
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control médico general',
            'documents' => [
                [
                    'description' => 'Estudio de alta resolución',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('estudio-6mb.pdf', 6000, 'application/pdf'),
                ],
            ],
        ])
        ->assertRedirect();

    expect(PatientDocument::query()->where('patient_user_id', $patient->id)->count())->toBe(1);
    app(SystemParameterServiceInterface::class)->forgetCache();
});

it('lists only own document history in new-appointment and lets patient preview and reuse existing pdfs mixed with new uploads', function (): void {
    Storage::fake('local');

    $chain = createAppointmentPlanningChain();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $otherPatient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $otherPatient->roles()->sync([$patientRole->id]);

    $previousBooking = AppointmentBooking::query()->create([
        'code' => 'CIT-PREV-001',
        'patient_user_id' => $patient->id,
        'outpatient_center' => 'Sucursal Central',
        'outpatient_location' => 'Clínica Principal',
        'specialty_name' => 'Medicina Interna',
        'doctor_name' => 'Dra. Elena Rostova',
        'appointment_date' => now()->subDays(10)->toDateString(),
        'appointment_time' => '10:00',
        'consultation_reason' => 'Control previo',
        'status' => 'completed',
    ]);

    $ownHistoryPath = "patient-documents/{$patient->id}/historial-ecg.pdf";
    Storage::disk('local')->put($ownHistoryPath, '%PDF-1.4 ecg history content');

    $ownHistoryDoc = PatientDocument::factory()->create([
        'patient_user_id' => $patient->id,
        'appointment_booking_id' => $previousBooking->id,
        'uploaded_by_user_id' => $patient->id,
        'description' => 'Electrocardiograma previo',
        'document_date' => now()->subDays(10)->toDateString(),
        'original_name' => 'historial-ecg.pdf',
        'stored_path' => $ownHistoryPath,
        'disk' => 'local',
        'size_bytes' => 102_400,
    ]);

    $otherHistoryPath = "patient-documents/{$otherPatient->id}/ajeno.pdf";
    Storage::disk('local')->put($otherHistoryPath, '%PDF-1.4 private other pdf');

    $otherHistoryDoc = PatientDocument::factory()->create([
        'patient_user_id' => $otherPatient->id,
        'uploaded_by_user_id' => $otherPatient->id,
        'description' => 'Documento ajeno',
        'stored_path' => $otherHistoryPath,
        'disk' => 'local',
    ]);

    // 1. Index returns only own history documents
    $this->actingAs($patient)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->has('existingDocuments', 1)
            ->where('existingDocuments.0.id', $ownHistoryDoc->id)
            ->where('existingDocuments.0.description', 'Electrocardiograma previo')
            ->where('existingDocuments.0.appointment.code', 'CIT-PREV-001')
        );

    // 2. Preview endpoint allows own PDF and blocks IDOR
    $previewResponse = $this->actingAs($patient)
        ->get("/new-appointment/documents/{$ownHistoryDoc->id}/preview")
        ->assertOk();

    expect($previewResponse->headers->get('content-type'))->toContain('application/pdf')
        ->and($previewResponse->headers->get('content-disposition'))->toContain('inline')
        ->and($previewResponse->headers->get('x-content-type-options'))->toBe('nosniff');

    $this->actingAs($patient)
        ->get("/new-appointment/documents/{$otherHistoryDoc->id}/preview")
        ->assertForbidden();

    // 3. Reject attaching another patient's document ID
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Revisión cardiológica',
            'existing_document_ids' => [$otherHistoryDoc->id],
        ])
        ->assertSessionHasErrors('existing_document_ids.0');

    // 4. Reject combined total > 3 (2 new + 2 reused)
    $secondHistoryDoc = PatientDocument::factory()->create([
        'patient_user_id' => $patient->id,
        'uploaded_by_user_id' => $patient->id,
        'description' => 'Perfil lipídico previo',
        'stored_path' => $ownHistoryPath,
        'disk' => 'local',
    ]);

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Revisión cardiológica',
            'existing_document_ids' => [$ownHistoryDoc->id, $secondHistoryDoc->id],
            'documents' => [
                [
                    'description' => 'Nuevo informe 1',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('nuevo-1.pdf', 150, 'application/pdf'),
                ],
                [
                    'description' => 'Nuevo informe 2',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('nuevo-2.pdf', 150, 'application/pdf'),
                ],
            ],
        ])
        ->assertSessionHasErrors('documents');

    // 5. Book appointment mixing 1 new PDF + 1 reused history PDF without duplicating history row
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Evaluación con informes mixtos',
            'existing_document_ids' => [$ownHistoryDoc->id],
            'documents' => [
                [
                    'description' => 'Analítica reciente',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('analitica-reciente.pdf', 220, 'application/pdf'),
                ],
            ],
        ])
        ->assertRedirect();

    $newBooking = AppointmentBooking::query()
        ->where('patient_user_id', $patient->id)
        ->where('consultation_reason', 'Evaluación con informes mixtos')
        ->firstOrFail();

    // No duplicate PatientDocument created for the reused one, and original appointment_booking_id preserved
    expect(PatientDocument::query()->where('patient_user_id', $patient->id)->count())->toBe(3)
        ->and($ownHistoryDoc->fresh()->appointment_booking_id)->toBe($previousBooking->id)
        ->and($newBooking->attachedDocuments()->count())->toBe(2);

    // Patient dashboard shows 2 attached documents for $newBooking (1 direct + 1 reused, no double count)
    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
            ->where('appointments.0.bookingId', $newBooking->id)
            ->where('appointments.0.documentsCount', 2)
        );
});

it('enforces per-user private storage quota in new-appointment and lets only patients free space from oldest files', function (): void {
    Storage::fake('local');

    $chain = createAppointmentPlanningChain();
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $superuserRole = Role::query()->where('slug', Role::SUPERUSER_SLUG)->firstOrFail();

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $otherPatient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $otherPatient->roles()->sync([$patientRole->id]);

    $superuser = User::factory()->create(['active_role_id' => $superuserRole->id]);
    $superuser->roles()->sync([$superuserRole->id]);

    $params = app(SystemParameterServiceInterface::class);
    $params->updateUserPrivateStorageQuotaMb(1, $superuser);

    $oldestPath = "patient-documents/{$patient->id}/antiguo-1.pdf";
    $newerPath = "patient-documents/{$patient->id}/reciente-2.pdf";
    $otherPath = "patient-documents/{$otherPatient->id}/ajeno.pdf";
    Storage::disk('local')->put($oldestPath, '%PDF-1.4 oldest');
    Storage::disk('local')->put($newerPath, '%PDF-1.4 newer');
    Storage::disk('local')->put($otherPath, '%PDF-1.4 other');

    $oldestDoc = PatientDocument::factory()->create([
        'patient_user_id' => $patient->id,
        'uploaded_by_user_id' => $patient->id,
        'description' => 'Informe antiguo 2024',
        'stored_path' => $oldestPath,
        'disk' => 'local',
        'size_bytes' => 500 * 1024,
        'created_at' => now()->subDays(20),
    ]);

    $newerDoc = PatientDocument::factory()->create([
        'patient_user_id' => $patient->id,
        'uploaded_by_user_id' => $patient->id,
        'description' => 'Informe reciente 2025',
        'stored_path' => $newerPath,
        'disk' => 'local',
        'size_bytes' => 400 * 1024,
        'created_at' => now()->subDays(2),
    ]);

    $otherDoc = PatientDocument::factory()->create([
        'patient_user_id' => $otherPatient->id,
        'uploaded_by_user_id' => $otherPatient->id,
        'description' => 'Archivo ajeno',
        'stored_path' => $otherPath,
        'disk' => 'local',
        'size_bytes' => 500 * 1024,
    ]);

    // 1. Patient receives storageQuota + oldestDocuments ordered oldest-first + canFreeStorageSpace = true
    $this->actingAs($patient)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('storageQuota.quotaMb', 1)
            ->where('storageQuota.usedBytes', 900 * 1024)
            ->where('canFreeStorageSpace', true)
            ->has('oldestDocuments', 2)
            ->where('oldestDocuments.0.id', $oldestDoc->id)
            ->where('oldestDocuments.1.id', $newerDoc->id)
        );

    // 2. Non-patient role (superuser) sees quota metadata but NEVER oldest-file cleanup options
    $this->actingAs($superuser)
        ->get('/new-appointment')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('new_appointment/Index')
            ->where('canFreeStorageSpace', false)
            ->has('oldestDocuments', 0)
            ->where('freeStorageSpaceUrl', null)
        );

    // 3. Uploading a 300 KB PDF (900 + 300 > 1024 KB) blocks booking creation with quota error
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control excediendo cuota',
            'documents' => [
                [
                    'description' => 'Estudio que excede cuota',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('excede.pdf', 300, 'application/pdf'),
                ],
            ],
        ])
        ->assertSessionHasErrors(['documents', 'storage_quota']);

    expect(
        AppointmentBooking::query()
            ->where('patient_user_id', $patient->id)
            ->where('consultation_reason', 'Control excediendo cuota')
            ->exists()
    )->toBeFalse();

    // 4. Reusing an existing history document adds 0 bytes and still succeeds even near quota
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Reutilizando historial cerca de cuota',
            'existing_document_ids' => [$newerDoc->id],
        ])
        ->assertRedirect();

    // 5. Non-patient roles are forbidden from calling free-space endpoint
    $this->actingAs($superuser)
        ->deleteJson('/new-appointment/documents/free-space', [
            'document_ids' => [$oldestDoc->id],
        ])
        ->assertForbidden();

    // 6. Patient deletes oldest file (anti-IDOR ignores $otherDoc->id), freeing 500 KB
    $freeResponse = $this->actingAs($patient)
        ->deleteJson('/new-appointment/documents/free-space', [
            'document_ids' => [$oldestDoc->id, $otherDoc->id],
        ])
        ->assertOk();

    expect($freeResponse->json('deletedIds'))->toBe([$oldestDoc->id])
        ->and($freeResponse->json('deletedCount'))->toBe(1)
        ->and($freeResponse->json('freedBytes'))->toBe(500 * 1024)
        ->and($freeResponse->json('storageQuota.usedBytes'))->toBe(400 * 1024);

    Storage::disk('local')->assertMissing($oldestPath);
    Storage::disk('local')->assertExists($otherPath);
    expect(PatientDocument::query()->find($otherDoc->id))->not->toBeNull();

    // Complete Step 4's active specialty booking so Step 7 can book again in the same specialty
    AppointmentBooking::query()
        ->where('patient_user_id', $patient->id)
        ->where('consultation_reason', 'Reutilizando historial cerca de cuota')
        ->update(['status' => AppointmentBookingStatus::Completed->value]);

    // 7. After freeing space (400 + 300 = 700 <= 1024 KB), booking with the 300 KB PDF succeeds
    $secondOpenSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => 'Consultorio 204',
        'slot_date' => $chain['openDate'],
        'start_time' => '11:00',
        'end_time' => '11:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'queue_number' => 3,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $secondOpenSlot->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '11:00',
            'consultation_reason' => 'Cita creada tras liberar espacio',
            'documents' => [
                [
                    'description' => 'Estudio tras liberar cuota',
                    'document_date' => now()->toDateString(),
                    'file' => UploadedFile::fake()->create('nuevo-libre.pdf', 300, 'application/pdf'),
                ],
            ],
        ])
        ->assertRedirect();

    expect(
        AppointmentBooking::query()
            ->where('patient_user_id', $patient->id)
            ->where('consultation_reason', 'Cita creada tras liberar espacio')
            ->exists()
    )->toBeTrue();

    $params->forgetCache();
});

if (! function_exists('createPatientUserWithNewAppointmentPermissions')) {
    function createPatientUserWithNewAppointmentPermissions(): User
    {
        $role = createRoleWithNewAppointmentPermissions('paciente', 'Paciente', [
            'new-appointment.read',
            'new-appointment.create',
        ]);

        $user = User::factory()->create([
            'active_role_id' => $role->id,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }
}

it('books appointments for a dependent minor and delegated adult while blocking unauthorized or revoked relatives', function (): void {
    $chain = createAppointmentPlanningChain();
    $owner = createPatientUserWithNewAppointmentPermissions();

    $secondSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'health_center_id' => $chain['center']->id,
        'ambulatory_id' => $chain['branch']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => $chain['openSlot']->consulting_room,
        'slot_date' => $chain['openDate'],
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 2,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    $minor = User::factory()->create([
        'name' => 'Lucas Menor',
        'email' => null,
        'is_dependent_account' => true,
    ]);
    PatientRelative::query()->create([
        'user_id' => $owner->id,
        'relative_user_id' => $minor->id,
        'relationship_type' => FamilyRelationshipType::Child->value,
        'management_mode' => RelativeManagementMode::MinorDependent->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
    ]);

    $delegatedMother = User::factory()->create(['name' => 'Rosa Madre']);
    PatientRelative::query()->create([
        'user_id' => $owner->id,
        'relative_user_id' => $delegatedMother->id,
        'relationship_type' => FamilyRelationshipType::Mother->value,
        'management_mode' => RelativeManagementMode::DelegatedAdult->value,
        'delegation_status' => RelativeDelegationStatus::Active->value,
        'delegation_reason' => RelativeDelegationReason::OlderAdult->value,
        'sworn_declaration_accepted' => true,
        'sworn_declaration_accepted_at' => now(),
    ]);

    $revokedFather = User::factory()->create(['name' => 'Pedro Revocado']);
    PatientRelative::query()->create([
        'user_id' => $owner->id,
        'relative_user_id' => $revokedFather->id,
        'relationship_type' => FamilyRelationshipType::Father->value,
        'management_mode' => RelativeManagementMode::LinkedOnly->value,
        'delegation_status' => RelativeDelegationStatus::Revoked->value,
    ]);

    $stranger = User::factory()->create();

    $this->actingAs($owner)
        ->get("/new-appointment?beneficiary_user_id={$minor->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('beneficiary.userId', $minor->id)
            ->has('eligibleBeneficiaries', 3)
        );

    $this->actingAs($owner)
        ->post('/new-appointment', [
            'beneficiary_user_id' => $minor->id,
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control pediátrico del menor',
        ])
        ->assertRedirect();

    $minorBooking = AppointmentBooking::query()
        ->where('patient_user_id', $minor->id)
        ->firstOrFail();

    expect($minorBooking->booked_by_user_id)->toBe($owner->id);

    $this->actingAs($owner)
        ->post('/new-appointment', [
            'beneficiary_user_id' => $delegatedMother->id,
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $secondSlot->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '10:00',
            'consultation_reason' => 'Control adulto mayor',
        ])
        ->assertRedirect();

    expect(AppointmentBooking::query()
        ->where('patient_user_id', $delegatedMother->id)
        ->where('booked_by_user_id', $owner->id)
        ->exists())->toBeTrue();

    $thirdSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'health_center_id' => $chain['center']->id,
        'ambulatory_id' => $chain['branch']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => $chain['openSlot']->consulting_room,
        'slot_date' => $chain['openDate'],
        'start_time' => '11:00',
        'end_time' => '11:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 3,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    foreach ([$revokedFather, $stranger] as $unauthorizedBeneficiary) {
        $this->actingAs($owner)
            ->post('/new-appointment', [
                'beneficiary_user_id' => $unauthorizedBeneficiary->id,
                'health_center_id' => $chain['center']->id,
                'ambulatory_id' => $chain['branch']->id,
                'medical_specialty_id' => $chain['specialty']->id,
                'doctor_id' => $chain['doctor']->id,
                'appointment_slot_id' => $thirdSlot->id,
                'appointment_date' => $chain['openDate'],
                'appointment_time' => '11:00',
                'consultation_reason' => 'Intento no autorizado',
            ])
            ->assertForbidden();
    }
});

it('enforces max one active appointment per specialty across modalities and reallows after terminal status', function (): void {
    $chain = createAppointmentPlanningChain();
    $patient = createPatientUserWithNewAppointmentPermissions();

    $extraSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'health_center_id' => $chain['center']->id,
        'ambulatory_id' => $chain['branch']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => $chain['openSlot']->consulting_room,
        'slot_date' => $chain['openDate'],
        'start_time' => '10:30',
        'end_time' => '11:00',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::Video->value,
        'queue_number' => 2,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    $otherSpecialty = MedicalSpecialty::factory()->create(['name' => 'Dermatología', 'is_active' => true]);
    $otherSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'health_center_id' => $chain['center']->id,
        'ambulatory_id' => $chain['branch']->id,
        'medical_specialty_id' => $otherSpecialty->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => 'Consultorio Derm',
        'slot_date' => $chain['openDate'],
        'start_time' => '11:00',
        'end_time' => '11:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'queue_number' => 3,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Primera cita en especialidad',
        ])
        ->assertRedirect();

    // Duplicate booking in same specialty via different modality is blocked
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $extraSlot->id,
            'appointment_modality' => AppointmentModality::Video->value,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '10:30',
            'consultation_reason' => 'Duplicada en videoconsulta',
        ])
        ->assertSessionHasErrors('medical_specialty_id');

    // Different specialty succeeds
    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $otherSpecialty->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $otherSlot->id,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '11:00',
            'consultation_reason' => 'Consulta en otra especialidad',
        ])
        ->assertRedirect();

    // Once first booking finishes or is cancelled, booking same specialty again succeeds
    AppointmentBooking::query()
        ->where('patient_user_id', $patient->id)
        ->where('medical_specialty_id', $chain['specialty']->id)
        ->update(['status' => AppointmentBookingStatus::Completed->value]);

    $this->actingAs($patient)
        ->post('/new-appointment', [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $extraSlot->id,
            'appointment_modality' => AppointmentModality::Video->value,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '10:30',
            'consultation_reason' => 'Nueva cita tras finalizar anterior',
        ])
        ->assertRedirect();
});

it('creates pending_confirmation bookings with immutable history when auto confirm is off and expires overdue bookings via command', function (): void {
    $params = app(SystemParameterServiceInterface::class);
    $paramActor = User::factory()->create();
    $params->updateAutoConfirmAppointments(false, $paramActor);

    try {
        $chain = createAppointmentPlanningChain();
        $patient = createPatientUserWithNewAppointmentPermissions();

        $this->actingAs($patient)
            ->post('/new-appointment', [
                'health_center_id' => $chain['center']->id,
                'ambulatory_id' => $chain['branch']->id,
                'medical_specialty_id' => $chain['specialty']->id,
                'doctor_id' => $chain['doctor']->id,
                'appointment_slot_id' => $chain['openSlot']->id,
                'appointment_date' => $chain['openDate'],
                'appointment_time' => '09:00',
                'consultation_reason' => 'Cita pendiente de confirmación',
            ])
            ->assertRedirect();

        $booking = AppointmentBooking::query()
            ->where('patient_user_id', $patient->id)
            ->latest('id')
            ->firstOrFail();

        expect($booking->status)->toBe(AppointmentBookingStatus::PendingConfirmation->value)
            ->and($booking->confirmed_at)->toBeNull()
            ->and(AppointmentBookingStatusHistory::query()
                ->where('appointment_booking_id', $booking->id)
                ->where('event_type', 'created')
                ->where('to_status', AppointmentBookingStatus::PendingConfirmation->value)
                ->exists())->toBeTrue();

        $booking->update([
            'appointment_date' => now()->subDay()->toDateString(),
        ]);

        $this->artisan('appointments:expire-unconfirmed')->assertSuccessful();

        $booking->refresh();
        expect($booking->status)->toBe(AppointmentBookingStatus::Expired->value)
            ->and($booking->expired_at)->not->toBeNull()
            ->and(AppointmentBookingStatusHistory::query()
                ->where('appointment_booking_id', $booking->id)
                ->where('event_type', 'expired')
                ->where('from_status', AppointmentBookingStatus::PendingConfirmation->value)
                ->where('to_status', AppointmentBookingStatus::Expired->value)
                ->exists())->toBeTrue();
    } finally {
        $params->updateAutoConfirmAppointments(true, $paramActor);
        $params->forgetCache();
    }
});

it('applies one month booking penalty after three consecutive no_show bookings and respects disabling penalty parameter', function (): void {
    $params = app(SystemParameterServiceInterface::class);
    $paramActor = User::factory()->create();
    $params->updateNoShowPenaltyEnabled(true, $paramActor);

    try {
        $chain = createAppointmentPlanningChain();
        $patient = createPatientUserWithNewAppointmentPermissions();

        foreach ([15, 10, 5] as $daysAgo) {
            AppointmentBooking::factory()->create([
                'patient_user_id' => $patient->id,
                'booked_by_user_id' => $patient->id,
                'medical_specialty_id' => $chain['specialty']->id,
                'appointment_date' => now()->subDays($daysAgo)->toDateString(),
                'status' => AppointmentBookingStatus::NoShow->value,
            ]);
        }

        $penaltyUntil = app(AppointmentLifecycleServiceInterface::class)
            ->applyNoShowPenaltyIfNeeded($patient);

        expect($penaltyUntil)->not->toBeNull()
            ->and($patient->refresh()->booking_penalty_until?->isFuture())->toBeTrue();

        $this->actingAs($patient)
            ->post('/new-appointment', [
                'health_center_id' => $chain['center']->id,
                'ambulatory_id' => $chain['branch']->id,
                'medical_specialty_id' => $chain['specialty']->id,
                'doctor_id' => $chain['doctor']->id,
                'appointment_slot_id' => $chain['openSlot']->id,
                'appointment_date' => $chain['openDate'],
                'appointment_time' => '09:00',
                'consultation_reason' => 'Bloqueado por ausencias',
            ])
            ->assertSessionHasErrors('beneficiary_user_id');

        $params->updateNoShowPenaltyEnabled(false, $paramActor);

        $this->actingAs($patient)
            ->post('/new-appointment', [
                'health_center_id' => $chain['center']->id,
                'ambulatory_id' => $chain['branch']->id,
                'medical_specialty_id' => $chain['specialty']->id,
                'doctor_id' => $chain['doctor']->id,
                'appointment_slot_id' => $chain['openSlot']->id,
                'appointment_date' => $chain['openDate'],
                'appointment_time' => '09:00',
                'consultation_reason' => 'Desbloqueado por parámetro',
            ])
            ->assertRedirect();
    } finally {
        $params->updateNoShowPenaltyEnabled(true, $paramActor);
        $params->forgetCache();
    }
});

it('shows arrival-order day message without turn number in toast for in_person bookings and keeps turn number for video bookings', function (): void {
    $chain = createAppointmentPlanningChain();
    $patientInPerson = createPatientUserWithNewAppointmentPermissions();
    $patientVideo = createPatientUserWithNewAppointmentPermissions();

    $chain['openSlot']->update([
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
    ]);

    $videoSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $chain['schedule']->id,
        'medical_specialty_id' => $chain['specialty']->id,
        'doctor_id' => $chain['doctor']->id,
        'consulting_room' => 'Sala Virtual 1',
        'slot_date' => $chain['openDate'],
        'start_time' => '11:00',
        'end_time' => '11:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::Video,
        'queue_number' => 2,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $this->actingAs($patientInPerson)
        ->post(route('new-appointment.store', ['role' => 'paciente']), [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $chain['openSlot']->id,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '09:00',
            'consultation_reason' => 'Control presencial',
        ])
        ->assertRedirect();

    $inPersonMessage = (string) session('inertia.flash_data.toast.message');
    expect($inPersonMessage)
        ->toContain('La atención es por orden de llegada el día de la cita.')
        ->not->toContain('Turno #');

    $this->actingAs($patientVideo)
        ->post(route('new-appointment.store', ['role' => 'paciente']), [
            'health_center_id' => $chain['center']->id,
            'ambulatory_id' => $chain['branch']->id,
            'medical_specialty_id' => $chain['specialty']->id,
            'doctor_id' => $chain['doctor']->id,
            'appointment_slot_id' => $videoSlot->id,
            'appointment_modality' => AppointmentModality::Video->value,
            'appointment_date' => $chain['openDate'],
            'appointment_time' => '11:00',
            'consultation_reason' => 'Control por videoconsulta',
        ])
        ->assertRedirect();

    $videoMessage = (string) session('inertia.flash_data.toast.message');
    expect($videoMessage)
        ->toContain('Turno #2')
        ->toContain('(orden de llegada)');
});
