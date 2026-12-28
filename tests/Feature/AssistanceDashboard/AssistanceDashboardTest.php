<?php

declare(strict_types=1);

use App\Enums\AppointmentBookingStatus;
use App\Enums\DoctorPrefix;
use App\Enums\FacilitySpaceType;
use App\Enums\Gender;
use App\Enums\ModuleType;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Enums\SpaceOperationalStatus;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\BranchFloor;
use App\Models\Doctor;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

function createAssistanceActor(string $roleSlug = 'asistencial', ?int $healthCenterId = null, ?int $ambulatoryId = null): User
{
    $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

    $user = User::factory()->create([
        'active_role_id' => $role->id,
        'active_health_center_id' => $healthCenterId,
        'active_ambulatory_id' => $ambulatoryId,
    ]);
    $user->roles()->sync([$role->id]);

    return $user;
}

function createAssistanceFacilityGraph(): array
{
    $centerA = HealthCenter::factory()->create(['name' => 'Clínica Araguaney Central', 'is_active' => true]);
    $centerB = HealthCenter::factory()->create(['name' => 'Centro Externo Sur', 'is_active' => true]);

    $branchA1 = Ambulatory::factory()->create(['health_center_id' => $centerA->id, 'name' => 'Sede Principal', 'is_active' => true]);
    $branchA2 = Ambulatory::factory()->create(['health_center_id' => $centerA->id, 'name' => 'Sede Este', 'is_active' => true]);
    $branchB1 = Ambulatory::factory()->create(['health_center_id' => $centerB->id, 'name' => 'Sede Externa', 'is_active' => true]);

    $floorA1 = BranchFloor::factory()->create(['ambulatory_id' => $branchA1->id, 'name' => 'Planta Baja', 'is_active' => true]);
    $spaceA1 = FacilitySpace::factory()->create([
        'branch_floor_id' => $floorA1->id,
        'space_type' => FacilitySpaceType::Office,
        'name' => 'Consultorio 04',
        'code' => 'C-04',
        'is_bookable' => true,
        'is_active' => true,
        'operational_status' => SpaceOperationalStatus::Available,
    ]);

    $specialtyCardio = MedicalSpecialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);
    $specialtyPediatria = MedicalSpecialty::factory()->create(['name' => 'Pediatría', 'is_active' => true]);

    $doctorUser1 = User::factory()->create(['name' => 'Dr. Alejandro Vargas']);
    $doctor1 = Doctor::factory()->create(['user_id' => $doctorUser1->id, 'is_active' => true]);
    $doctor1->healthCenters()->sync([$centerA->id]);
    $doctor1->ambulatories()->sync([$branchA1->id, $branchA2->id]);
    $doctor1->specialties()->sync([$specialtyCardio->id]);

    $doctorUser2 = User::factory()->create(['name' => 'Dra. Laura Ortiz']);
    $doctor2 = Doctor::factory()->create(['user_id' => $doctorUser2->id, 'is_active' => true]);
    $doctor2->healthCenters()->sync([$centerA->id]);
    $doctor2->ambulatories()->sync([$branchA2->id]);
    $doctor2->specialties()->sync([$specialtyCardio->id]);

    $doctorUserOther = User::factory()->create(['name' => 'Dr. Pedro Pediatra']);
    $doctorOther = Doctor::factory()->create(['user_id' => $doctorUserOther->id, 'is_active' => true]);
    $doctorOther->healthCenters()->sync([$centerA->id]);
    $doctorOther->ambulatories()->sync([$branchA2->id]);
    $doctorOther->specialties()->sync([$specialtyPediatria->id]);

    $today = now()->toDateString();
    $schedule1 = AppointmentSchedule::query()->create([
        'name' => 'Agenda Mañana',
        'health_center_id' => $centerA->id,
        'ambulatory_id' => $branchA1->id,
        'medical_specialty_id' => $specialtyCardio->id,
        'doctor_id' => $doctor1->id,
        'facility_space_id' => $spaceA1->id,
        'period_type' => 'monthly',
        'start_date' => $today,
        'end_date' => now()->addDays(15)->toDateString(),
        'shift_preset' => 'morning',
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 3,
        'visibility' => 'public',
        'appointment_modality' => 'in_person',
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    $slot1 = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule1->id,
        'health_center_id' => $centerA->id,
        'ambulatory_id' => $branchA1->id,
        'medical_specialty_id' => $specialtyCardio->id,
        'doctor_id' => $doctor1->id,
        'facility_space_id' => $spaceA1->id,
        'consulting_room' => 'Consultorio 04',
        'slot_date' => $today,
        'start_time' => '09:00',
        'end_time' => '09:20',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => 'in_person',
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    $schedule2 = AppointmentSchedule::query()->create([
        'name' => 'Agenda Sede Este',
        'health_center_id' => $centerA->id,
        'ambulatory_id' => $branchA2->id,
        'medical_specialty_id' => $specialtyCardio->id,
        'doctor_id' => $doctor2->id,
        'period_type' => 'monthly',
        'start_date' => $today,
        'end_date' => now()->addDays(15)->toDateString(),
        'shift_preset' => 'morning',
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 3,
        'visibility' => 'public',
        'appointment_modality' => 'in_person',
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    $tomorrow = now()->addDay()->toDateString();
    $targetSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule2->id,
        'health_center_id' => $centerA->id,
        'ambulatory_id' => $branchA2->id,
        'medical_specialty_id' => $specialtyCardio->id,
        'doctor_id' => $doctor2->id,
        'consulting_room' => 'Consultorio Este 02',
        'slot_date' => $tomorrow,
        'start_time' => '10:00',
        'end_time' => '10:20',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => 'in_person',
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    return compact(
        'centerA',
        'centerB',
        'branchA1',
        'branchA2',
        'branchB1',
        'spaceA1',
        'specialtyCardio',
        'specialtyPediatria',
        'doctor1',
        'doctor2',
        'doctorOther',
        'schedule1',
        'slot1',
        'targetSlot',
        'today',
        'tomorrow',
    );
}

it('registers assistance-dashboard as a consulta module, enforces role access, and shares real KPIs and stage counts', function (): void {
    $this->get('/assistance-dashboard')->assertRedirect('/login');

    $module = Module::query()->where('name', 'assistance-dashboard')->firstOrFail();
    expect($module->display_name)->toBe('Dashboard Personal Asistencial')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'assistance-dashboard.read')->exists())->toBeTrue();

    // Patient role is forbidden
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/assistance-dashboard')
        ->assertForbidden();

    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $patientUser = User::factory()->create(['name' => 'Ana Rita Chacón']);
    UsersProfile::factory()->create([
        'user_id' => $patientUser->id,
        'first_name' => 'Ana Rita',
        'last_name' => 'Chacón',
        'photo_path' => 'avatars/patient-ana.jpg',
    ]);
    UsersProfile::factory()->create([
        'user_id' => $facility['doctor1']->user_id,
        'first_name' => 'Alejandro',
        'last_name' => 'Vargas',
        'photo_path' => 'avatars/doctor-vargas.jpg',
    ]);

    AppointmentBooking::factory()->pendingConfirmation()->create([
        'patient_user_id' => $patientUser->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    $this->actingAs($assistant)
        ->get('/assistance-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('assistance_dashboard/Index')
            ->has('bookings', 1)
            ->where('bookings.0.patientPhotoUrl', fn (?string $url): bool => $url !== null && str_contains($url, 'patient-ana.jpg'))
            ->where('bookings.0.doctorPhotoUrl', fn (?string $url): bool => $url !== null && str_contains($url, 'doctor-vargas.jpg'))
            ->where('bookings.0.shiftPeriod', 'morning')
            ->where('bookings.0.shiftLabel', 'Jornada Mañana')
            ->missing('bookings.0.coverageSummary')
            ->missing('bookings.0.insuranceProvider')
            ->missing('bookings.0.insuranceApprovalCode')
            ->where('bookings.0.canToggleCheckIn', false)
            ->where('bookings.0.canAssignArrivalOrder', false)
            ->where('kpis.pendingCheckins', 1)
            ->where('kpis.checkedInWithOrder', 0)
            ->where('kpis.checkedInTotal', 0)
            ->where('kpis.checkedInWithoutOrder', 0)
            ->where('kpis.availableRooms', 1)
            ->where('kpis.totalRooms', 1)
            ->where('stageCounts.pending_confirmation', 1)
        );

    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/assistance-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('assistance_dashboard/Index')
        );
});

it('scales arrival order to doctor daily agenda capacity, enforces uniqueness per doctor and day, and frees cancelled numbers', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    // Add 2 more attention slots for doctor1 on today -> daily total = 3 slots
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $facility['schedule1']->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'facility_space_id' => $facility['spaceA1']->id,
        'consulting_room' => 'Consultorio 04',
        'slot_date' => $facility['today'],
        'start_time' => '09:30',
        'end_time' => '09:50',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => 'in_person',
        'queue_number' => 2,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $facility['schedule1']->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'facility_space_id' => $facility['spaceA1']->id,
        'consulting_room' => 'Consultorio 04',
        'slot_date' => $facility['today'],
        'start_time' => '10:00',
        'end_time' => '10:20',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => 'in_person',
        'queue_number' => 3,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $bookingA = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_slot_id' => $facility['slot1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    $bookingB = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:30',
    ]);

    $bookingOtherHour = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '10:00',
    ]);

    $bookingOtherDoctor = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA2']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor2']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    // Verify dailyCapacity equals total slots configured for doctor1 on today (3)
    $this->actingAs($assistant)
        ->get('/assistance-dashboard?date='.$facility['today'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.0.dailyCapacity', 3)
        );

    // Assign #1 to bookingA
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingA->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();

    expect($bookingA->fresh()->arrival_order)->toBe(1);

    // Duplicate #1 for same doctor (same hour OR different hour same day) must fail with 422
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingB->id}/arrival-order", ['arrival_order' => 1])
        ->assertSessionHasErrors(['arrival_order']);

    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingOtherHour->id}/arrival-order", ['arrival_order' => 1])
        ->assertSessionHasErrors(['arrival_order']);

    // Same #1 for a DIFFERENT doctor on the same day is allowed
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingOtherDoctor->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();
    expect($bookingOtherDoctor->fresh()->arrival_order)->toBe(1);

    // Order exceeding daily agenda capacity (3) must fail
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingB->id}/arrival-order", ['arrival_order' => 4])
        ->assertSessionHasErrors(['arrival_order']);

    // Assigned turno is IRREVERSIBLE for all roles: cannot be modified or cleared via arrival-order endpoint
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingA->id}/arrival-order", ['arrival_order' => 2])
        ->assertSessionHasErrors(['arrival_order']);
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingA->id}/arrival-order", ['arrival_order' => null])
        ->assertSessionHasErrors(['arrival_order']);
    expect($bookingA->fresh()->arrival_order)->toBe(1);

    // Cancelling bookingA releases #1 so bookingB can reuse it immediately
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingA->id}/cancel", ['reason' => 'Paciente no pudo asistir hoy'])
        ->assertRedirect();

    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingB->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();
    expect($bookingB->fresh()->arrival_order)->toBe(1);
});

it('toggles Por Chequear <-> Chequeado and requires Chequeado before sending to Preconsulta', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $pendingBooking = AppointmentBooking::factory()->pendingConfirmation()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '08:30',
    ]);

    // Pending confirmation bookings cannot be checked in yet
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$pendingBooking->id}/check-in", ['checked_in' => true])
        ->assertSessionHasErrors(['checked_in']);

    $booking = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    // Cannot send to preconsulta without check-in
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/preconsultation")
        ->assertSessionHasErrors(['status']);

    expect($booking->fresh()->status)->toBe(AppointmentBookingStatus::Confirmed->value);

    // Mark as Chequeado
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$booking->id}/check-in", ['checked_in' => true])
        ->assertRedirect();

    $checked = $booking->fresh();
    expect($checked->checked_in_at)->not->toBeNull()
        ->and($checked->checked_in_by_user_id)->toBe($assistant->id)
        ->and($checked->status)->toBe(AppointmentBookingStatus::WaitingAttention->value);

    // Revert back to Por Chequear
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$booking->id}/check-in", ['checked_in' => false])
        ->assertRedirect();

    $reverted = $booking->fresh();
    expect($reverted->checked_in_at)->toBeNull()
        ->and($reverted->checked_in_by_user_id)->toBeNull()
        ->and($reverted->status)->toBe(AppointmentBookingStatus::Confirmed->value);

    // Re-check and send to preconsulta
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$booking->id}/check-in", ['checked_in' => true])
        ->assertRedirect();

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/preconsultation")
        ->assertRedirect();

    expect($booking->fresh()->status)->toBe(AppointmentBookingStatus::Preconsultation->value);

    // Booking now appears in ?stage=preconsultation
    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=preconsultation&date='.$facility['today'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 1)
            ->where('bookings.0.id', $booking->id)
        );
});

it('confirms pending bookings and cancels bookings with mandatory reason and audit fields', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $booking = AppointmentBooking::factory()->pendingConfirmation()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_slot_id' => $facility['slot1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
        'arrival_order' => 1,
    ]);

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/confirm")
        ->assertRedirect();

    expect($booking->fresh()->status)->toBe(AppointmentBookingStatus::Confirmed->value)
        ->and($booking->fresh()->confirmed_by_user_id)->toBe($assistant->id)
        ->and($booking->fresh()->confirmed_at)->not->toBeNull();

    // Missing reason fails validation
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/cancel", ['reason' => ''])
        ->assertSessionHasErrors(['reason']);

    // Valid cancellation persists audit fields, releases arrival_order and reopens slot
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/cancel", ['reason' => 'Solicitud telefónica del paciente'])
        ->assertRedirect();

    $cancelled = $booking->fresh();
    expect($cancelled->status)->toBe(AppointmentBookingStatus::Cancelled->value)
        ->and($cancelled->cancelled_by_user_id)->toBe($assistant->id)
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelled->cancellation_reason)->toBe('Solicitud telefónica del paciente')
        ->and($cancelled->arrival_order)->toBeNull()
        ->and($facility['slot1']->fresh()->status)->toBe(SlotStatus::Available);
});

it('restricts rescheduling to the same health center and specialty while allowing another branch of that center', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $booking = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_slot_id' => $facility['slot1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
        'arrival_order' => 2,
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    // Reject branch belonging to another health center
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/reschedule", [
            'ambulatory_id' => $facility['branchB1']->id,
            'doctor_id' => $facility['doctor2']->id,
            'appointment_date' => $facility['tomorrow'],
            'appointment_slot_id' => $facility['targetSlot']->id,
        ])
        ->assertSessionHasErrors(['ambulatory_id']);

    // Reject doctor who does not offer the original specialty at the target branch
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/reschedule", [
            'ambulatory_id' => $facility['branchA2']->id,
            'doctor_id' => $facility['doctorOther']->id,
            'appointment_date' => $facility['tomorrow'],
            'appointment_slot_id' => $facility['targetSlot']->id,
        ])
        ->assertSessionHasErrors(['doctor_id']);

    // Valid reschedule to another branch of the SAME health center and specialty
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/reschedule", [
            'ambulatory_id' => $facility['branchA2']->id,
            'doctor_id' => $facility['doctor2']->id,
            'appointment_date' => $facility['tomorrow'],
            'appointment_slot_id' => $facility['targetSlot']->id,
        ])
        ->assertRedirect();

    $rescheduled = $booking->fresh();
    expect($rescheduled->health_center_id)->toBe($facility['centerA']->id)
        ->and($rescheduled->medical_specialty_id)->toBe($facility['specialtyCardio']->id)
        ->and($rescheduled->ambulatory_id)->toBe($facility['branchA2']->id)
        ->and($rescheduled->doctor_id)->toBe($facility['doctor2']->id)
        ->and($rescheduled->appointment_date?->toDateString())->toBe($facility['tomorrow'])
        ->and($rescheduled->appointment_slot_id)->toBe($facility['targetSlot']->id)
        ->and($rescheduled->arrival_order)->toBeNull()
        ->and($rescheduled->rescheduled_at)->not->toBeNull()
        ->and($rescheduled->rescheduled_by_user_id)->toBe($assistant->id)
        ->and($facility['slot1']->fresh()->status)->toBe(SlotStatus::Available)
        ->and($facility['targetSlot']->fresh()->status)->toBe(SlotStatus::Booked);

    // Appears under ?stage=rescheduled for the clinic day when the action happened
    $clinicToday = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))->toDateString();
    $clinicTodayFormatted = CarbonImmutable::parse($clinicToday)->format('d/m/Y');

    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=rescheduled&date='.$clinicToday)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 1)
            ->where('bookings.0.id', $booking->id)
            ->where('bookings.0.isRescheduled', true)
            ->where('bookings.0.appointmentDate', $facility['tomorrow'])
            ->where('bookings.0.rescheduledDateFormatted', $clinicTodayFormatted)
            ->where('stageCounts.rescheduled', 1)
        );
});

it('reschedules strictly by day and quotas with prefixed doctors, modality filtering, and blocks no-op same-day reschedules', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);
    $clinicToday = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))->toDateString();
    $tomorrow = CarbonImmutable::parse($clinicToday)->addDay()->toDateString();
    $dayAfter = CarbonImmutable::parse($clinicToday)->addDays(2)->toDateString();

    $booking = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_slot_id' => $facility['slot1']->id,
        'appointment_date' => $clinicToday,
        'appointment_time' => '09:00',
        'appointment_modality' => 'in_person',
        'arrival_order' => 2,
        'checked_in_at' => now(),
        'checked_in_by_user_id' => $assistant->id,
        'status' => AppointmentBookingStatus::WaitingAttention->value,
    ]);

    $extraSameDaySlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $facility['schedule1']->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'consulting_room' => 'Consultorio 01',
        'slot_date' => $clinicToday,
        'start_time' => '15:00',
        'end_time' => '15:30',
        'appointment_modality' => 'in_person',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'queue_number' => 2,
        'status' => SlotStatus::Available,
    ]);

    $dayAfterInPerson = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $facility['schedule1']->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'consulting_room' => 'Consultorio 01',
        'slot_date' => $dayAfter,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'appointment_modality' => 'in_person',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'queue_number' => 1,
        'status' => SlotStatus::Available,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $facility['schedule1']->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'consulting_room' => 'Consultorio 01',
        'slot_date' => $tomorrow,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'appointment_modality' => 'video',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'queue_number' => 1,
        'status' => SlotStatus::Available,
    ]);

    // 1. Options return prefixed doctor names and clinic today
    $optionsResponse = $this->actingAs($assistant)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/reschedule-options")
        ->assertOk()
        ->assertJsonPath('canReschedule', true)
        ->assertJsonPath('today', $clinicToday);

    expect($optionsResponse->json('booking.doctorName'))->toMatch('/^(Dr\.|Dra\.|Lic\.|Licda\.|Od\.|Bioan\.|T\.S\.U\.|MSc\.|Esp\.)\s+/');

    // 2. Availability returns DoctorAvailabilityResponse shape, excludes original date and telemedicine-only day
    $availabilityResponse = $this->actingAs($assistant)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/reschedule-availability?ambulatory_id={$facility['branchA1']->id}&doctor_id={$facility['doctor1']->id}")
        ->assertOk()
        ->assertJsonPath('today', $clinicToday)
        ->assertJsonPath('first_available_date', $dayAfter)
        ->assertJsonPath("day_summaries.{$dayAfter}.max_patients", 1)
        ->assertJsonPath("day_summaries.{$dayAfter}.booked_count", 0)
        ->assertJsonPath("day_summaries.{$dayAfter}.available_spots", 1)
        ->assertJsonPath("day_summaries.{$dayAfter}.shift_label", 'Jornada Mañana');

    expect(array_keys($availabilityResponse->json('days')))->not->toContain($clinicToday)
        ->and(array_keys($availabilityResponse->json('days')))->not->toContain($tomorrow)
        ->and(array_keys($availabilityResponse->json('days')))->toContain($dayAfter);

    // 3. Rejects no-op reschedule (same branch + same doctor + same date)
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/reschedule", [
            'ambulatory_id' => $facility['branchA1']->id,
            'doctor_id' => $facility['doctor1']->id,
            'appointment_date' => $clinicToday,
        ])
        ->assertSessionHasErrors(['appointment_date']);

    // 4. Succeeds with day-only payload (no appointment_slot_id / appointment_time)
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$booking->id}/reschedule", [
            'ambulatory_id' => $facility['branchA1']->id,
            'doctor_id' => $facility['doctor1']->id,
            'appointment_date' => $dayAfter,
        ])
        ->assertRedirect();

    $updated = $booking->fresh();
    expect($updated->appointment_date?->toDateString())->toBe($dayAfter)
        ->and($updated->appointment_slot_id)->toBe($dayAfterInPerson->id)
        ->and($updated->status)->toBe(AppointmentBookingStatus::Confirmed->value)
        ->and($updated->arrival_order)->toBeNull()
        ->and($updated->checked_in_at)->toBeNull()
        ->and($updated->rescheduled_at)->not->toBeNull()
        ->and($extraSameDaySlot->fresh()->status)->toBe(SlotStatus::Available)
        ->and($dayAfterInPerson->fresh()->status)->toBe(SlotStatus::Booked);
});

it('counts rescheduled and cancelled bookings by clinic action day in America/Caracas including late-evening UTC rollover', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);
    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $clinicToday = '2026-12-21';
    $futureDate = '2026-12-24';
    $tomorrowDate = '2026-12-22';

    // 2026-12-21 21:30 America/Caracas == 2026-12-22 01:30 UTC (next day in UTC)
    $eveningClinicActionUtc = CarbonImmutable::parse('2026-12-21 21:30:00', $clinicTimezone)->setTimezone('UTC');

    $rescheduledBooking = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $futureDate,
        'appointment_time' => '09:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
        'rescheduled_at' => $eveningClinicActionUtc,
        'rescheduled_by_user_id' => $assistant->id,
    ]);

    $cancelledBooking = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $tomorrowDate,
        'appointment_time' => '10:00',
        'status' => AppointmentBookingStatus::Cancelled->value,
        'cancelled_at' => $eveningClinicActionUtc,
        'cancelled_by_user_id' => $assistant->id,
        'cancellation_reason' => 'Reagendada por paciente',
    ]);

    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=rescheduled&date='.$clinicToday)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 1)
            ->where('bookings.0.id', $rescheduledBooking->id)
            ->where('bookings.0.appointmentDate', $futureDate)
            ->where('bookings.0.rescheduledDateFormatted', '21/12/2026')
            ->where('stageCounts.rescheduled', 1)
            ->where('stageCounts.cancelled', 1)
        );

    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=cancelled&date='.$clinicToday)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 1)
            ->where('bookings.0.id', $cancelledBooking->id)
            ->where('bookings.0.cancelledDateFormatted', '21/12/2026')
            ->where('stageCounts.cancelled', 1)
            ->where('stageCounts.rescheduled', 1)
        );

    // Next clinic day should NOT count evening Caracas actions from 2026-12-21
    $this->actingAs($assistant)
        ->get('/assistance-dashboard?date='.$tomorrowDate)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('stageCounts.rescheduled', 0)
            ->where('stageCounts.cancelled', 0)
        );
});

it('tracks confirmedTodayCount using confirmed_at for real clinic today while keeping confirmedTotal scoped to the agenda date', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);
    $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
    $clinicNow = CarbonImmutable::now($clinicTimezone);
    $clinicToday = $clinicNow->toDateString();
    $clinicTodayFormatted = $clinicNow->format('d/m/Y');
    $futureDate = $clinicNow->addDays(14)->toDateString();

    $futureBooking = AppointmentBooking::factory()->pendingConfirmation()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $futureDate,
        'appointment_time' => '09:00',
    ]);

    // Auto-confirmed booking (confirmed_by_user_id is null) must be excluded from confirmedTodayCount
    AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $futureDate,
        'appointment_time' => '10:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
        'confirmed_at' => now(),
        'confirmed_by_user_id' => null,
    ]);

    // Confirmed then cancelled today must also be excluded from confirmedTodayCount
    // (but counted in cancelledTodayCount)
    AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $futureDate,
        'appointment_time' => '11:00',
        'status' => AppointmentBookingStatus::Cancelled->value,
        'confirmed_at' => now(),
        'confirmed_by_user_id' => $assistant->id,
        'cancelled_at' => now(),
        'cancelled_by_user_id' => $assistant->id,
    ]);

    // Rescheduled today for a future date must be counted in rescheduledTodayCount
    AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $futureDate,
        'appointment_time' => '12:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
        'rescheduled_at' => now(),
        'rescheduled_by_user_id' => $assistant->id,
    ]);

    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$futureBooking->id}/confirm")
        ->assertRedirect();

    expect($futureBooking->fresh()->confirmed_at)->not->toBeNull()
        ->and($futureBooking->fresh()->confirmed_by_user_id)->toBe($assistant->id);

    // Viewing pending_confirmation on the future date still shows today's real counts
    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=pending_confirmation&date='.$futureDate)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('clinicToday', $clinicToday)
            ->where('kpis.confirmedTodayCount', 1)
            ->where('kpis.rescheduledTodayCount', 1)
            ->where('kpis.cancelledTodayCount', 1)
        );

    // Viewing confirmed stage on the future date exposes confirmedDateFormatted with today's date
    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=to_check&date='.$futureDate)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('bookings.0.id', $futureBooking->id)
            ->where('bookings.0.confirmedDateFormatted', $clinicTodayFormatted)
            ->where('kpis.confirmedTodayCount', 1)
        );

    // Viewing confirmed stage on real clinic today keeps confirmedTotal = 0 (only scheduled for today)
    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=to_check&date='.$clinicToday)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('kpis.confirmedTotal', 0)
            ->where('kpis.confirmedTodayCount', 1)
        );
});

it('returns full booking details via JSON endpoint and enforces authorization and facility scope', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);
    $otherCenterAssistant = createAssistanceActor('asistencial', $facility['centerB']->id, $facility['branchB1']->id);
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id, 'name' => 'Carlos Méndez']);
    $patient->roles()->sync([$patientRole->id]);

    $booking = AppointmentBooking::factory()->create([
        'patient_user_id' => $patient->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_slot_id' => $facility['slot1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
        'consultation_reason' => 'Dolor torácico intermitente',
        'lab_exams' => ['Electrocardiograma', 'Perfil lipídico'],
    ]);

    // Patient is forbidden
    $this->actingAs($patient)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/details")
        ->assertForbidden();

    // Staff from another health center is forbidden (anti-IDOR)
    $this->actingAs($otherCenterAssistant)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/details")
        ->assertForbidden();

    // Authorized assistant receives full details including consultation reason
    $this->actingAs($assistant)
        ->getJson("/assistance-dashboard/bookings/{$booking->id}/details")
        ->assertOk()
        ->assertJsonPath('id', $booking->id)
        ->assertJsonPath('patientName', 'Carlos Méndez')
        ->assertJsonPath('consultationReason', 'Dolor torácico intermitente')
        ->assertJsonMissingPath('coverageSummary')
        ->assertJsonMissingPath('insuranceProvider')
        ->assertJsonMissingPath('insuranceApprovalCode')
        ->assertJsonPath('labExams.0', 'Electrocardiograma')
        ->assertJsonPath('labExams.1', 'Perfil lipídico')
        ->assertJsonPath('healthCenterName', 'Clínica Araguaney Central')
        ->assertJsonPath('branchName', 'Sede Principal');
});

it('allows editing arrival order only in Por Chequear statuses', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $confirmed = AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
    ]);

    $waiting = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:20',
    ]);

    $pending = AppointmentBooking::factory()->pendingConfirmation()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:40',
    ]);

    $preconsult = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '10:00',
        'status' => AppointmentBookingStatus::Preconsultation->value,
    ]);

    $inConsult = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '10:20',
        'status' => AppointmentBookingStatus::InConsultation->value,
    ]);

    $completed = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '10:40',
        'status' => AppointmentBookingStatus::Completed->value,
    ]);

    // Editable in Confirmed and WaitingAttention (Por Chequear)
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$confirmed->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();
    expect($confirmed->fresh()->arrival_order)->toBe(1);

    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$waiting->id}/arrival-order", ['arrival_order' => 2])
        ->assertRedirect();
    expect($waiting->fresh()->arrival_order)->toBe(2);

    // Rejected in PendingConfirmation, Preconsultation, InConsultation, Completed
    foreach ([$pending, $preconsult, $inConsult, $completed] as $lockedBooking) {
        $this->actingAs($assistant)
            ->patch("/assistance-dashboard/bookings/{$lockedBooking->id}/arrival-order", ['arrival_order' => 3])
            ->assertSessionHasErrors(['arrival_order']);
        expect($lockedBooking->fresh()->arrival_order)->toBeNull();
    }
});

it('supports calling patients and deferring to the end of the queue only after a call in Por Chequear and En Preconsulta', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    // Expand slots to 3 for doctor1 today -> daily capacity = 3
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $facility['schedule1']->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'facility_space_id' => $facility['spaceA1']->id,
        'consulting_room' => 'Consultorio 04',
        'slot_date' => $facility['today'],
        'start_time' => '09:30',
        'end_time' => '09:50',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => 'in_person',
        'queue_number' => 2,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $facility['schedule1']->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'facility_space_id' => $facility['spaceA1']->id,
        'consulting_room' => 'Consultorio 04',
        'slot_date' => $facility['today'],
        'start_time' => '10:00',
        'end_time' => '10:20',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => 'in_person',
        'queue_number' => 3,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    $bookingNoOrder = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
    ]);

    // Cannot call without arrival order
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingNoOrder->id}/call")
        ->assertSessionHasErrors(['status']);

    $bookingA = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:15',
        'arrival_order' => 1,
    ]);

    $bookingB = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:30',
        'arrival_order' => 2,
    ]);

    $bookingPreconsult = AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '10:00',
        'status' => AppointmentBookingStatus::Preconsultation->value,
        'arrival_order' => 3,
    ]);

    // Cannot defer BEFORE calling
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingA->id}/defer")
        ->assertSessionHasErrors(['status']);

    // Call bookingA
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingA->id}/call")
        ->assertRedirect();

    $bookingA->refresh();
    expect($bookingA->call_count)->toBe(1)
        ->and($bookingA->called_at)->not->toBeNull()
        ->and($bookingA->called_by_user_id)->toBe($assistant->id)
        ->and($bookingA->statusHistories()->where('event_type', 'patient_called')->exists())->toBeTrue();

    // Defer bookingA -> moves from #1 to #4 (max assigned 3 + 1), even past capacity 3
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingA->id}/defer")
        ->assertRedirect();

    $bookingA->refresh();
    expect($bookingA->arrival_order)->toBe(4)
        ->and($bookingA->deferred_count)->toBe(1)
        ->and($bookingA->deferred_at)->not->toBeNull()
        ->and($bookingA->deferred_by_user_id)->toBe($assistant->id)
        ->and($bookingA->statusHistories()->where('event_type', 'patient_deferred')->exists())->toBeTrue();

    // Immediate second defer without a fresh call must fail
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingA->id}/defer")
        ->assertSessionHasErrors(['status']);

    // #1 is now freed and can be assigned to bookingNoOrder
    $this->actingAs($assistant)
        ->patch("/assistance-dashboard/bookings/{$bookingNoOrder->id}/arrival-order", ['arrival_order' => 1])
        ->assertRedirect();
    expect($bookingNoOrder->fresh()->arrival_order)->toBe(1);

    // Calling and deferring works in En Preconsulta too -> moves from #3 to #5
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingPreconsult->id}/call")
        ->assertRedirect();
    $this->actingAs($assistant)
        ->post("/assistance-dashboard/bookings/{$bookingPreconsult->id}/defer")
        ->assertRedirect();

    expect($bookingPreconsult->fresh()->arrival_order)->toBe(5)
        ->and($bookingPreconsult->fresh()->deferred_count)->toBe(1);

    // Verify details JSON includes calling/deferred audit fields
    $this->actingAs($assistant)
        ->getJson("/assistance-dashboard/bookings/{$bookingA->id}/details")
        ->assertOk()
        ->assertJsonPath('callCount', 1)
        ->assertJsonPath('deferredCount', 1)
        ->assertJsonPath('calledByName', $assistant->name)
        ->assertJsonPath('deferredByName', $assistant->name);
});

it('computes Ordenados KPI counting checked-in bookings with arrival order vs total checked-in', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    // 2 checked-in WITH arrival order
    AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
        'arrival_order' => 1,
    ]);
    AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:20',
        'status' => AppointmentBookingStatus::Preconsultation->value,
        'arrival_order' => 2,
    ]);

    // 1 checked-in WITHOUT arrival order
    AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:40',
        'arrival_order' => null,
    ]);

    // Non-checked-in pending confirmation (excluded)
    AppointmentBooking::factory()->pendingConfirmation()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '10:00',
    ]);

    // Cancelled checked-in (excluded)
    AppointmentBooking::factory()->checkedIn($assistant->id)->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '10:20',
        'status' => AppointmentBookingStatus::Cancelled->value,
    ]);

    $this->actingAs($assistant)
        ->get('/assistance-dashboard?date='.$facility['today'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('kpis.checkedInWithOrder', 2)
            ->where('kpis.checkedInTotal', 3)
            ->where('kpis.checkedInWithoutOrder', 1)
            ->where('kpis.confirmedTotal', 3)
            ->where('kpis.inConsultation', 0)
            ->where('kpis.totalActiveDay', 4)
        );
});

it('resolves shiftPeriod and shiftLabel into Jornada Mañana (< 12:00) and Jornada Tarde (>= 12:00)', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '11:59',
    ]);

    AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '12:00',
    ]);

    AppointmentBooking::factory()->create([
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $facility['doctor1']->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '15:30',
    ]);

    $this->actingAs($assistant)
        ->get('/assistance-dashboard?date='.$facility['today'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 3)
            ->where('bookings.0.shiftPeriod', 'morning')
            ->where('bookings.0.shiftLabel', 'Jornada Mañana')
            ->where('bookings.1.shiftPeriod', 'afternoon')
            ->where('bookings.1.shiftLabel', 'Jornada Tarde')
            ->where('bookings.2.shiftPeriod', 'afternoon')
            ->where('bookings.2.shiftLabel', 'Jornada Tarde')
        );
});

it('formats patient short name, gender, age, prefixed short doctor name, and requested date in card payload', function (): void {
    $facility = createAssistanceFacilityGraph();
    $assistant = createAssistanceActor('asistencial', $facility['centerA']->id, $facility['branchA1']->id);

    $patientUser = User::factory()->create(['name' => 'Ranses Alejandro Jiménez Domínguez']);
    UsersProfile::factory()->create([
        'user_id' => $patientUser->id,
        'first_name' => 'Ranses Alejandro',
        'last_name' => 'Jiménez Domínguez',
        'gender' => Gender::Male,
        'birth_date' => now()->subYears(36)->subMonth()->toDateString(),
        'nacionality' => 'V',
        'dni' => '22014778',
    ]);

    $femaleDoctorUser = User::factory()->create(['name' => 'Laura Sofía Ortiz Mendoza']);
    UsersProfile::factory()->create([
        'user_id' => $femaleDoctorUser->id,
        'first_name' => 'Laura Sofía',
        'last_name' => 'Ortiz Mendoza',
        'gender' => Gender::Female,
    ]);
    $licdaDoctor = Doctor::factory()->create([
        'user_id' => $femaleDoctorUser->id,
        'professional_prefix' => DoctorPrefix::Licda,
        'is_active' => true,
    ]);
    $licdaDoctor->healthCenters()->sync([$facility['centerA']->id]);
    $licdaDoctor->ambulatories()->sync([$facility['branchA1']->id]);
    $licdaDoctor->specialties()->sync([$facility['specialtyCardio']->id]);

    $fallbackFemaleUser = User::factory()->create(['name' => 'Elena María Silva Rojas']);
    UsersProfile::factory()->create([
        'user_id' => $fallbackFemaleUser->id,
        'first_name' => 'Elena María',
        'last_name' => 'Silva Rojas',
        'gender' => Gender::Female,
    ]);
    $fallbackFemaleDoctor = Doctor::factory()->create([
        'user_id' => $fallbackFemaleUser->id,
        'professional_prefix' => null,
        'is_active' => true,
    ]);
    $fallbackFemaleDoctor->healthCenters()->sync([$facility['centerA']->id]);
    $fallbackFemaleDoctor->ambulatories()->sync([$facility['branchA1']->id]);
    $fallbackFemaleDoctor->specialties()->sync([$facility['specialtyCardio']->id]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientUser->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $licdaDoctor->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '08:00',
        'created_at' => '2026-12-18 14:30:00',
    ]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $patientUser->id,
        'health_center_id' => $facility['centerA']->id,
        'ambulatory_id' => $facility['branchA1']->id,
        'medical_specialty_id' => $facility['specialtyCardio']->id,
        'doctor_id' => $fallbackFemaleDoctor->id,
        'appointment_date' => $facility['today'],
        'appointment_time' => '09:00',
        'created_at' => '2026-12-19 10:00:00',
    ]);

    $expectedAppointmentDate = CarbonImmutable::parse($facility['today'])->format('d/m/Y');

    $this->actingAs($assistant)
        ->get('/assistance-dashboard?date='.$facility['today'])
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('bookings', 2)
            ->where('bookings.0.patientName', 'Ranses Jiménez')
            ->where('bookings.0.patientFullName', 'Ranses Alejandro Jiménez Domínguez')
            ->where('bookings.0.patientGender', 'M')
            ->where('bookings.0.patientGenderLabel', 'Masculino')
            ->where('bookings.0.patientAgeLabel', '36 años')
            ->where('bookings.0.doctorName', 'Licda. Laura Ortiz')
            ->where('bookings.0.appointmentDateFormatted', $expectedAppointmentDate)
            ->missing('bookings.0.requestedAtFormatted')
            ->where('bookings.1.doctorName', 'Dra. Elena Silva')
            ->where('bookings.1.appointmentDateFormatted', $expectedAppointmentDate)
        );
});
