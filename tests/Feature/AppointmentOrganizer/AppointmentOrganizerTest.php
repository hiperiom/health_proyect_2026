<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\DoctorPrefix;
use App\Enums\Gender;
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
use App\Models\BranchFloor;
use App\Models\ConsultingRoom;
use App\Models\Doctor;
use App\Models\DoctorBranchSpecialty;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\NonWorkingDay;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function createOrganizerSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

/**
 * @return array{
 *     healthCenter: HealthCenter,
 *     branch: Ambulatory,
 *     floor: BranchFloor,
 *     space: FacilitySpace,
 *     specialty: MedicalSpecialty,
 *     doctor: Doctor
 * }
 */
function createScheduleHierarchy(?string $specialtyName = 'Cardiología'): array
{
    $healthCenter = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create([
        'health_center_id' => $healthCenter->id,
        'is_active' => true,
    ]);
    $floor = BranchFloor::factory()->groundFloor()->create([
        'ambulatory_id' => $branch->id,
        'is_active' => true,
    ]);
    $space = FacilitySpace::factory()->office()->create([
        'branch_floor_id' => $floor->id,
        'is_active' => true,
        'is_bookable' => true,
    ]);
    $specialty = MedicalSpecialty::factory()->create([
        'name' => $specialtyName ?? 'Cardiología',
        'is_active' => true,
    ]);
    $doctor = Doctor::factory()->create(['is_active' => true]);

    $healthCenter->medicalSpecialties()->sync([$specialty->id]);
    $branch->medicalSpecialties()->sync([$specialty->id]);
    $healthCenter->doctors()->sync([$doctor->id]);
    $branch->doctors()->sync([$doctor->id]);
    $doctor->specialties()->sync([$specialty->id]);
    DoctorBranchSpecialty::query()->firstOrCreate([
        'doctor_id' => $doctor->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
    ]);

    return [
        'healthCenter' => $healthCenter,
        'branch' => $branch,
        'floor' => $floor,
        'space' => $space,
        'specialty' => $specialty,
        'doctor' => $doctor,
    ];
}

it('redirects guests and forbids roles without appointment-organizer module access', function (): void {
    $this->get('/appointment-organizer')->assertRedirect('/login');

    Module::query()->firstOrCreate(
        ['name' => 'appointment-organizer'],
        ['display_name' => 'Organizador de Citas']
    );

    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/appointment-organizer')
        ->assertForbidden();
});

it('enforces mandatory health center, branch, medical specialty, doctor, and strict maximum of 2 patients per hour', function (): void {
    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Cardiología');

    // Missing health_center_id, ambulatory_id, medical_specialty_id, and doctor_id fail
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Sin jerarquía',
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::FullDay->value,
            'start_time' => '08:00',
            'end_time' => '16:00',
            'break_start_time' => '12:00',
            'break_end_time' => '13:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertSessionHasErrors([
            'health_center_id',
            'ambulatory_id',
            'medical_specialty_id',
            'doctor_id',
        ]);

    // More than 2 patients per hour fails strictly
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Sobrecarga',
            'health_center_id' => $hierarchy['healthCenter']->id,
            'ambulatory_id' => $hierarchy['branch']->id,
            'medical_specialty_id' => $hierarchy['specialty']->id,
            'doctor_id' => $hierarchy['doctor']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::FullDay->value,
            'start_time' => '08:00',
            'end_time' => '16:00',
            'patients_per_hour' => 3,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertSessionHasErrors('patients_per_hour');
});

it('validates hierarchical relationships between health center, branch, specialty, and doctor and returns options in Inertia payload', function (): void {
    $admin = createOrganizerSuperuser();
    $hierarchyA = createScheduleHierarchy('Cardiología');
    $hierarchyB = createScheduleHierarchy('Pediatría');
    $expectedCenterCount = HealthCenter::query()->where('is_active', true)->count();
    $expectedBranchCount = Ambulatory::query()->where('is_active', true)->whereNotNull('health_center_id')->count();

    // Inertia payload includes availableHealthCenters and availableBranches with relational IDs
    $this->actingAs($admin)
        ->get('/appointment-organizer?view=weekly&date=2026-12-14')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->has('availableHealthCenters', $expectedCenterCount)
            ->has('availableBranches', $expectedBranchCount)
            ->where('availableHealthCenters', fn ($centers): bool => collect($centers)->pluck('id')->contains($hierarchyA['healthCenter']->id))
            ->where('availableBranches', fn ($branches): bool => collect($branches)->contains(
                fn (array $branch): bool => $branch['id'] === $hierarchyA['branch']->id
                    && $branch['healthCenterId'] === $hierarchyA['healthCenter']->id
            ))
        );

    // Branch belonging to a different health center fails
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $hierarchyA['healthCenter']->id,
            'ambulatory_id' => $hierarchyB['branch']->id,
            'medical_specialty_id' => $hierarchyA['specialty']->id,
            'doctor_id' => $hierarchyA['doctor']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('ambulatory_id');

    // Specialty not enabled for the selected branch fails
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $hierarchyA['healthCenter']->id,
            'ambulatory_id' => $hierarchyA['branch']->id,
            'medical_specialty_id' => $hierarchyB['specialty']->id,
            'doctor_id' => $hierarchyA['doctor']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('medical_specialty_id');

    // Doctor not assigned to the selected specialty or branch fails
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $hierarchyA['healthCenter']->id,
            'ambulatory_id' => $hierarchyA['branch']->id,
            'medical_specialty_id' => $hierarchyA['specialty']->id,
            'doctor_id' => $hierarchyB['doctor']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('doctor_id');

    // Doctor with no assigned health center or branch cannot create a schedule
    $unassignedDoctor = Doctor::factory()->create(['is_active' => true]);
    $unassignedDoctor->specialties()->sync([$hierarchyA['specialty']->id]);

    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $hierarchyA['healthCenter']->id,
            'ambulatory_id' => $hierarchyA['branch']->id,
            'medical_specialty_id' => $hierarchyA['specialty']->id,
            'doctor_id' => $unassignedDoctor->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('doctor_id');

    // Multi-specialty doctor assigned to branch for only one specialty cannot schedule the other specialty there
    $secondSpecialty = MedicalSpecialty::factory()->create(['name' => 'Endocrinología', 'is_active' => true]);
    $hierarchyA['doctor']->specialties()->syncWithoutDetaching([$secondSpecialty->id]);
    $hierarchyA['branch']->medicalSpecialties()->syncWithoutDetaching([$secondSpecialty->id]);

    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'health_center_id' => $hierarchyA['healthCenter']->id,
            'ambulatory_id' => $hierarchyA['branch']->id,
            'medical_specialty_id' => $secondSpecialty->id,
            'doctor_id' => $hierarchyA['doctor']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1],
        ])
        ->assertSessionHasErrors('doctor_id');
});

it('generates weekly Mon-Fri slots with default 8am-4pm schedule, 12pm-1pm break, and skips non-working days', function (): void {
    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Cardiología');
    $healthCenter = $hierarchy['healthCenter'];
    $branch = $hierarchy['branch'];
    $specialty = $hierarchy['specialty'];
    $doctor = $hierarchy['doctor'];

    // Register Wednesday 2026-12-16 as a holiday (non-working day) via the dedicated module
    $this->actingAs($admin)
        ->post('/non-working-days', [
            'date' => '2026-12-16',
            'title' => 'Feriado Clínico',
            'type' => NonWorkingDayType::Holiday->value,
            'is_recurring' => false,
        ])
        ->assertRedirect();

    // Start on Monday 2026-12-14 (weekly = Mon 14 to Sun 20; Mon-Fri minus Wed 16 = 4 working days)
    // 08:00-16:00 with 12:00-13:00 break at 2 patients/hour = 7 hours * 2 = 14 attention slots + 1 break = 15 blocks/day * 4 = 60 blocks
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Cardiología Semanal',
            'health_center_id' => $healthCenter->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'facility_space_id' => $hierarchy['space']->id,
            'consulting_room' => 'Consultorio 1',
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::FullDay->value,
            'start_time' => '08:00',
            'end_time' => '16:00',
            'break_start_time' => '12:00',
            'break_end_time' => '13:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertRedirect();

    $schedule = AppointmentSchedule::query()->where('name', 'Cardiología Semanal')->firstOrFail();

    expect($schedule->health_center_id)->toBe($healthCenter->id)
        ->and($schedule->ambulatory_id)->toBe($branch->id)
        ->and($schedule->slots()->where('health_center_id', $healthCenter->id)->where('ambulatory_id', $branch->id)->count())->toBe(60)
        ->and($schedule->slots()->where('slot_type', SlotType::Attention->value)->count())->toBe(56)
        ->and($schedule->slots()->where('slot_type', SlotType::Break->value)->count())->toBe(4)
        ->and($schedule->slots()->whereDate('slot_date', '2026-12-16')->count())->toBe(0)
        ->and($schedule->slots()->whereDate('slot_date', '2026-12-19')->count())->toBe(0);

    // Moving a break block or resizing an attention block works dynamically
    $breakSlot = $schedule->slots()
        ->where('slot_type', SlotType::Break->value)
        ->whereDate('slot_date', '2026-12-14')
        ->firstOrFail();

    // Move break to 16:00-17:00 on Monday 14
    $this->actingAs($admin)
        ->patch("/appointment-organizer/slots/{$breakSlot->id}", [
            'slot_date' => '2026-12-14',
            'start_time' => '16:00',
            'end_time' => '17:00',
        ])
        ->assertRedirect();

    expect($breakSlot->fresh()->start_time)->toBe('16:00')
        ->and($breakSlot->fresh()->end_time)->toBe('17:00');

    // Trying to move a slot onto the holiday 2026-12-16 is rejected
    $attentionSlot = $schedule->slots()
        ->where('slot_type', SlotType::Attention->value)
        ->whereDate('slot_date', '2026-12-14')
        ->where('start_time', '08:00')
        ->firstOrFail();

    $this->actingAs($admin)
        ->patch("/appointment-organizer/slots/{$attentionSlot->id}", [
            'slot_date' => '2026-12-16',
            'start_time' => '08:00',
            'end_time' => '08:30',
        ])
        ->assertSessionHasErrors('slot_date');

    // Toggle visibility from public to private
    $this->actingAs($admin)
        ->patch("/appointment-organizer/slots/{$attentionSlot->id}", [
            'visibility' => SlotVisibility::Private->value,
        ])
        ->assertRedirect();

    expect($attentionSlot->fresh()->visibility)->toBe(SlotVisibility::Private);

    // Delete schedule cascades and removes all its slots
    $this->actingAs($admin)
        ->delete("/appointment-organizer/schedules/{$schedule->id}")
        ->assertRedirect();

    expect(AppointmentSlot::query()->where('appointment_schedule_id', $schedule->id)->count())->toBe(0);
});

it('renders weekly, monthly, and annual views with all 8 period options and supports enabling weekends manually', function (): void {
    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Pediatría');

    // Create a Saturday-only 1-patient/hour schedule (60-min slots)
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Guardia Sabatina',
            'health_center_id' => $hierarchy['healthCenter']->id,
            'ambulatory_id' => $hierarchy['branch']->id,
            'medical_specialty_id' => $hierarchy['specialty']->id,
            'doctor_id' => $hierarchy['doctor']->id,
            'facility_space_id' => $hierarchy['space']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-19', // Saturday
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Private->value,
            'work_days' => [6],
        ])
        ->assertRedirect();

    expect(AppointmentSlot::query()->whereDate('slot_date', '2026-12-19')->count())->toBe(4);

    // Verify Inertia props on weekly and annual views
    $this->actingAs($admin)
        ->get('/appointment-organizer?view=weekly&date=2026-12-19')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->has('availablePeriods', 8)
            ->where('calendar.stats.privateSlots', 4)
        );

    $this->actingAs($admin)
        ->get('/appointment-organizer?view=annual&date=2026-12-19')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('calendar.dailySummary.2026-12-19.privateCount', 4)
        );

    // Clearing slots when registering a non-working day via the dedicated module removes available slots
    $this->actingAs($admin)
        ->post('/non-working-days', [
            'date' => '2026-12-19',
            'title' => 'Mantenimiento Eléctrico',
            'type' => NonWorkingDayType::AdministrativeBlock->value,
            'clear_existing_slots' => true,
        ])
        ->assertRedirect();

    expect(AppointmentSlot::query()->whereDate('slot_date', '2026-12-19')->count())->toBe(0);

    $nwd = NonWorkingDay::query()->where('title', 'Mantenimiento Eléctrico')->firstOrFail();
    $this->actingAs($admin)
        ->delete("/non-working-days/{$nwd->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('non_working_days', ['id' => $nwd->id]);
});

it('only allows consulting non-working days from appointment-organizer and rejects legacy mutation endpoints', function (): void {
    $admin = createOrganizerSuperuser();
    $nwd = NonWorkingDay::query()->create([
        'date' => '2026-12-24',
        'title' => 'Víspera de Navidad',
        'type' => NonWorkingDayType::Holiday->value,
    ]);

    $this->actingAs($admin)
        ->get('/appointment-organizer?view=weekly&date=2026-12-21')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('calendar.nonWorkingDays', fn ($days): bool => collect($days)->pluck('id')->contains($nwd->id))
        );

    $this->actingAs($admin)
        ->post('/appointment-organizer/non-working-days', [
            'date' => '2026-12-25',
            'title' => 'Navidad',
            'type' => NonWorkingDayType::Holiday->value,
        ])
        ->assertNotFound();

    $this->actingAs($admin)
        ->delete("/appointment-organizer/non-working-days/{$nwd->id}")
        ->assertNotFound();
});

it('shows only available consulting rooms for the chosen days/times and blocks double-booking server-side', function (): void {
    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Cardiología');
    $specialty = $hierarchy['specialty'];

    $roomA = ConsultingRoom::query()->orderBy('code')->firstOrFail();
    $roomB = ConsultingRoom::query()->orderBy('code')->skip(1)->firstOrFail();
    // Ensure seeded consulting rooms belong to the test branch floor for branch-scoped validation
    if ($roomA->branch_floor_id !== null) {
        $roomFloor = BranchFloor::query()->find($roomA->branch_floor_id);
        if ($roomFloor !== null) {
            $roomBranch = Ambulatory::query()->findOrFail($roomFloor->ambulatory_id);
            $roomCenter = HealthCenter::query()->findOrFail($roomBranch->health_center_id);
            $roomCenter->medicalSpecialties()->syncWithoutDetaching([$specialty->id]);
            $roomBranch->medicalSpecialties()->syncWithoutDetaching([$specialty->id]);
            $roomCenter->doctors()->syncWithoutDetaching([$hierarchy['doctor']->id]);
            $roomBranch->doctors()->syncWithoutDetaching([$hierarchy['doctor']->id]);
            DoctorBranchSpecialty::query()->firstOrCreate([
                'doctor_id' => $hierarchy['doctor']->id,
                'ambulatory_id' => $roomBranch->id,
                'medical_specialty_id' => $specialty->id,
            ]);
            $hierarchy['healthCenter'] = $roomCenter;
            $hierarchy['branch'] = $roomBranch;
        }
    }

    // 1. Before any schedules, all active consulting rooms are available (10 seeded + 1 hierarchy space)
    $expectedRooms = ConsultingRoom::query()->where('is_active', true)->count();
    $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-14&period_type=weekly&start_time=08:00&end_time=12:00&work_days=1,2,3,4,5')
        ->assertOk()
        ->assertJsonPath('totalActive', $expectedRooms)
        ->assertJsonPath('occupiedCount', 0)
        ->assertJsonCount($expectedRooms, 'rooms');

    // 2. Book roomA for Mon-Fri Morning (08:00-12:00) on week of 2026-12-14
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Cardiología Mañana',
            'health_center_id' => $hierarchy['healthCenter']->id,
            'ambulatory_id' => $hierarchy['branch']->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $hierarchy['doctor']->id,
            'consulting_room_id' => $roomA->id,
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertRedirect();

    $schedule = AppointmentSchedule::query()->where('name', 'Cardiología Mañana')->firstOrFail();
    expect($schedule->consulting_room_id)->toBe($roomA->id)
        ->and($schedule->consulting_room)->toBe($roomA->name);

    // 3. Query overlapping window (09:00-13:00 Mon-Fri): roomA must NOT appear; 1 occupied
    $overlappingResponse = $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-14&period_type=weekly&start_time=09:00&end_time=13:00&work_days=1,2,3,4,5')
        ->assertOk()
        ->assertJsonPath('totalActive', $expectedRooms)
        ->assertJsonPath('occupiedCount', 1)
        ->assertJsonCount($expectedRooms - 1, 'rooms');

    $availableIds = collect($overlappingResponse->json('rooms'))->pluck('id')->all();
    expect($availableIds)->not->toContain($roomA->id)
        ->and($availableIds)->toContain($roomB->id);

    // 4. Query non-overlapping Afternoon window (13:00-17:00 Mon-Fri): roomA IS available again!
    $afternoonResponse = $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-14&period_type=weekly&start_time=13:00&end_time=17:00&work_days=1,2,3,4,5')
        ->assertOk()
        ->assertJsonPath('occupiedCount', 0)
        ->assertJsonCount($expectedRooms, 'rooms');

    expect(collect($afternoonResponse->json('rooms'))->pluck('id')->all())->toContain($roomA->id);

    // 5. Query non-overlapping day (Saturday 2026-12-19 morning): roomA IS available!
    $saturdayResponse = $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-19&period_type=daily&start_time=08:00&end_time=12:00&work_days=6')
        ->assertOk()
        ->assertJsonPath('occupiedCount', 0)
        ->assertJsonCount($expectedRooms, 'rooms');

    expect(collect($saturdayResponse->json('rooms'))->pluck('id')->all())->toContain($roomA->id);

    // 6. Server-side validation rejects creating another schedule with roomA on an overlapping window (with a different doctor)
    $otherDoctor = Doctor::factory()->create(['is_active' => true]);
    $hierarchy['healthCenter']->doctors()->attach($otherDoctor->id);
    $hierarchy['branch']->doctors()->attach($otherDoctor->id);
    $otherDoctor->specialties()->sync([$specialty->id]);

    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Choque Consultorio',
            'health_center_id' => $hierarchy['healthCenter']->id,
            'ambulatory_id' => $hierarchy['branch']->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $otherDoctor->id,
            'consulting_room_id' => $roomA->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-15',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [2],
        ])
        ->assertSessionHasErrors('consulting_room_id');

    // 7. Creating a manual slot in roomA during an occupied hour is rejected, while roomB succeeds
    $otherSpecialty = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);

    $this->actingAs($admin)
        ->post('/appointment-organizer/slots', [
            'medical_specialty_id' => $otherSpecialty->id,
            'consulting_room_id' => $roomA->id,
            'slot_date' => '2026-12-14',
            'start_time' => '08:00',
            'end_time' => '08:30',
            'slot_type' => SlotType::Attention->value,
            'visibility' => SlotVisibility::Public->value,
        ])
        ->assertSessionHasErrors('consulting_room_id');

    $this->actingAs($admin)
        ->post('/appointment-organizer/slots', [
            'medical_specialty_id' => $otherSpecialty->id,
            'consulting_room_id' => $roomB->id,
            'slot_date' => '2026-12-14',
            'start_time' => '08:00',
            'end_time' => '08:30',
            'slot_type' => SlotType::Attention->value,
            'visibility' => SlotVisibility::Public->value,
        ])
        ->assertRedirect();

    // Single-slot availability endpoint excludes roomA for 08:00-08:30 on 2026-12-14,
    // EXCEPT when ignore_slot_id matches the slot occupying it
    $occupyingSlot = $schedule->slots()
        ->whereDate('slot_date', '2026-12-14')
        ->where('start_time', '08:00')
        ->firstOrFail();

    $slotAvailWithoutIgnore = $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?slot_date=2026-12-14&start_time=08:00&end_time=08:30')
        ->assertOk();
    expect(collect($slotAvailWithoutIgnore->json('rooms'))->pluck('id')->all())->not->toContain($roomA->id);

    $slotAvailWithIgnore = $this->actingAs($admin)
        ->getJson("/appointment-organizer/available-consulting-rooms?slot_date=2026-12-14&start_time=08:00&end_time=08:30&ignore_slot_id={$occupyingSlot->id}")
        ->assertOk();
    expect(collect($slotAvailWithIgnore->json('rooms'))->pluck('id')->all())->toContain($roomA->id);
});

it('assigns sequential queue numbers, supports mixed appointment modalities per turn, and prevents overlapping schedules for the same doctor', function (): void {
    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Medicina Interna');
    $healthCenter = $hierarchy['healthCenter'];
    $branch = $hierarchy['branch'];
    $specialty = $hierarchy['specialty'];
    $doctor = $hierarchy['doctor'];

    // 1. Morning schedule (08:00-10:00, 2 patients/hour = 4 numbered turns) with custom modalities per turn number
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Agenda Mixta Mañana',
            'health_center_id' => $healthCenter->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'facility_space_id' => $hierarchy['space']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-15',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'modality_preset' => 'custom',
            'slot_modalities' => [
                '1' => AppointmentModality::InPerson->value,
                '2' => AppointmentModality::Video->value,
                '3' => AppointmentModality::Video->value,
                '4' => AppointmentModality::Laboratory->value,
            ],
            'work_days' => [2],
        ])
        ->assertRedirect();

    $slots = AppointmentSlot::query()
        ->where('doctor_id', $doctor->id)
        ->whereDate('slot_date', '2026-12-15')
        ->orderBy('queue_number')
        ->get();

    expect($slots)->toHaveCount(4)
        ->and($slots->pluck('queue_number')->all())->toBe([1, 2, 3, 4])
        ->and($slots->map(fn (AppointmentSlot $s): string => $s->appointment_modality->value)->all())->toBe([
            AppointmentModality::InPerson->value,
            AppointmentModality::Video->value,
            AppointmentModality::Video->value,
            AppointmentModality::Laboratory->value,
        ]);

    // 2. Overlapping schedule for the SAME doctor on the SAME day (even with another modality) MUST fail
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Agenda en conflicto',
            'health_center_id' => $healthCenter->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-15',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '09:00',
            'end_time' => '11:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::Video->value,
            'work_days' => [2],
        ])
        ->assertSessionHasErrors('doctor_id');

    // 3. Non-overlapping afternoon schedule for the SAME doctor on the SAME day MUST succeed
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Agenda Tarde 100% Video',
            'health_center_id' => $healthCenter->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-15',
            'shift_preset' => ScheduleShiftPreset::Afternoon->value,
            'start_time' => '14:00',
            'end_time' => '16:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::Video->value,
            'modality_preset' => '100_percent',
            'work_days' => [2],
        ])
        ->assertRedirect();

    expect(
        AppointmentSlot::query()
            ->where('doctor_id', $doctor->id)
            ->whereDate('slot_date', '2026-12-15')
            ->where('appointment_modality', AppointmentModality::Video->value)
            ->count()
    )->toBe(4);
});

it('loads personal organizer mode scoped to a focused doctor and isolates their schedules and slots', function (): void {
    $admin = createOrganizerSuperuser();
    $hierarchyA = createScheduleHierarchy('Cardiología Personal');
    $hierarchyB = createScheduleHierarchy('Pediatría Global');

    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Agenda Personal Dr. A',
            'health_center_id' => $hierarchyA['healthCenter']->id,
            'ambulatory_id' => $hierarchyA['branch']->id,
            'medical_specialty_id' => $hierarchyA['specialty']->id,
            'doctor_id' => $hierarchyA['doctor']->id,
            'facility_space_id' => $hierarchyA['space']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-15',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [2],
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Agenda Otro Dr. B',
            'health_center_id' => $hierarchyB['healthCenter']->id,
            'ambulatory_id' => $hierarchyB['branch']->id,
            'medical_specialty_id' => $hierarchyB['specialty']->id,
            'doctor_id' => $hierarchyB['doctor']->id,
            'facility_space_id' => $hierarchyB['space']->id,
            'period_type' => SchedulePeriod::Daily->value,
            'start_date' => '2026-12-15',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [2],
        ])
        ->assertRedirect();

    $this->actingAs($admin)
        ->get("/appointment-organizer?doctor_id={$hierarchyA['doctor']->id}&personal=1&view=weekly&date=2026-12-15")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('filters.personal', true)
            ->where('filters.doctor_id', (string) $hierarchyA['doctor']->id)
            ->where('focusedDoctor.id', $hierarchyA['doctor']->id)
            ->where('focusedDoctor.isActive', true)
            ->where('focusedDoctor.hasOperationalFacility', true)
            ->where('focusedDoctor.specialtyIds', [$hierarchyA['specialty']->id])
            ->where('focusedDoctor.healthCenterIds', [$hierarchyA['healthCenter']->id])
            ->where('focusedDoctor.ambulatoryIds', [$hierarchyA['branch']->id])
            ->where("focusedDoctor.specialtiesByBranch.{$hierarchyA['branch']->id}", [$hierarchyA['specialty']->id])
            ->has('focusedDoctor.healthCenters', 1)
            ->has('focusedDoctor.branches', 1)
            ->has('calendar.schedules', 1)
            ->where('calendar.schedules.0.doctorId', $hierarchyA['doctor']->id)
            ->has('calendar.slots', 1)
            ->where('calendar.slots.0.doctorId', $hierarchyA['doctor']->id)
        );
});

it('surfaces missing operational facility state for unassigned doctors in personal organizer mode', function (): void {
    $admin = createOrganizerSuperuser();
    $unassignedDoctor = Doctor::factory()->create([
        'user_id' => User::factory()->create(['name' => 'Dr. Sin Sede Personal'])->id,
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->get("/appointment-organizer?doctor_id={$unassignedDoctor->id}&personal=1")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('filters.personal', true)
            ->where('focusedDoctor.id', $unassignedDoctor->id)
            ->where('focusedDoctor.hasOperationalFacility', false)
        );
});

it('falls back gracefully when personal organizer mode references a non-existent doctor', function (): void {
    $admin = createOrganizerSuperuser();

    $this->actingAs($admin)
        ->get('/appointment-organizer?doctor_id=999999&personal=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('filters.personal', false)
            ->where('focusedDoctor', null)
        );
});

it('renews an active schedule in place for the next period preserving historical slots and skipping non-working days', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', config('app.clinic_timezone', 'America/Caracas')));

    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Cardiología');

    $this->actingAs($admin)
        ->post('/dashboard/superusuario/appointment-organizer/schedules', [
            'name' => 'Cardiología Semanal',
            'health_center_id' => $hierarchy['healthCenter']->id,
            'ambulatory_id' => $hierarchy['branch']->id,
            'medical_specialty_id' => $hierarchy['specialty']->id,
            'doctor_id' => $hierarchy['doctor']->id,
            'facility_space_id' => $hierarchy['space']->id,
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => '2026-12-21',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1, 3, 5],
        ])
        ->assertRedirect();

    $schedule = AppointmentSchedule::query()->firstOrFail();
    $originalId = $schedule->id;
    $originalSlotsCount = AppointmentSlot::query()->where('appointment_schedule_id', $originalId)->count();
    $sampleSlot = AppointmentSlot::query()->where('appointment_schedule_id', $originalId)->firstOrFail();
    $sampleSlot->update(['status' => 'booked', 'patient_name' => 'Paciente Histórico']);

    // Next weekly period is 2026-12-28..2027-01-03 (Mon 28, Wed 30, Fri Jan 1). Block Jan 1 as non-working.
    NonWorkingDay::query()->create([
        'date' => '2027-01-01',
        'title' => 'Año Nuevo',
        'type' => NonWorkingDayType::Holiday->value,
        'is_recurring' => true,
    ]);

    $this->actingAs($admin)
        ->getJson("/dashboard/superusuario/appointment-organizer/schedules/renewable?doctor_id={$hierarchy['doctor']->id}")
        ->assertOk()
        ->assertJsonPath('schedules.0.id', $originalId)
        ->assertJsonPath('schedules.0.isExpired', false)
        ->assertJsonPath('schedules.0.nextStartDate', '2026-12-28')
        ->assertJsonPath('schedules.0.nextEndDate', '2027-01-03')
        ->assertJsonPath('schedules.0.skippedNonWorkingDays', 1)
        ->assertJsonPath('schedules.0.estimatedAttentionSlots', 4)
        ->assertJsonPath('schedules.0.canRenew', true);

    $this->actingAs($admin)
        ->patch("/dashboard/superusuario/appointment-organizer/schedules/{$originalId}/renew")
        ->assertRedirect();

    $schedule->refresh();
    expect($schedule->id)->toBe($originalId)
        ->and($schedule->start_date->toDateString())->toBe('2026-12-28')
        ->and($schedule->end_date->toDateString())->toBe('2027-01-03')
        ->and($schedule->is_active)->toBeTrue();

    // Historical slot and booking remain untouched
    $sampleSlot->refresh();
    expect($sampleSlot->status->value)->toBe('booked')
        ->and($sampleSlot->patient_name)->toBe('Paciente Histórico');

    // Original slots (6) + new slots (4; Fri Jan 1 skipped) = 10
    expect(AppointmentSlot::query()->where('appointment_schedule_id', $originalId)->count())
        ->toBe($originalSlotsCount + 4);
    expect(AppointmentSlot::query()->where('appointment_schedule_id', $originalId)->whereDate('slot_date', '2027-01-01')->count())
        ->toBe(0);
});

it('restarts an expired schedule from today instead of generating slots in the past', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', config('app.clinic_timezone', 'America/Caracas')));

    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Pediatría');

    $this->actingAs($admin)
        ->post('/dashboard/superusuario/appointment-organizer/schedules', [
            'name' => 'Pediatría Vencida',
            'health_center_id' => $hierarchy['healthCenter']->id,
            'ambulatory_id' => $hierarchy['branch']->id,
            'medical_specialty_id' => $hierarchy['specialty']->id,
            'doctor_id' => $hierarchy['doctor']->id,
            'facility_space_id' => $hierarchy['space']->id,
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => '2026-11-02',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '09:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertRedirect();

    $schedule = AppointmentSchedule::query()->firstOrFail();
    $schedule->update(['is_active' => false]);

    $this->actingAs($admin)
        ->getJson("/dashboard/superusuario/appointment-organizer/schedules/renewable?doctor_id={$hierarchy['doctor']->id}")
        ->assertOk()
        ->assertJsonPath('schedules.0.isExpired', true)
        ->assertJsonPath('schedules.0.nextStartDate', '2026-12-21')
        ->assertJsonPath('schedules.0.nextEndDate', '2026-12-27')
        ->assertJsonPath('schedules.0.canRenew', true);

    $this->actingAs($admin)
        ->patch("/dashboard/superusuario/appointment-organizer/schedules/{$schedule->id}/renew")
        ->assertRedirect();

    $schedule->refresh();
    expect($schedule->start_date->toDateString())->toBe('2026-12-21')
        ->and($schedule->end_date->toDateString())->toBe('2026-12-27')
        ->and($schedule->is_active)->toBeTrue();

    // No slots created between old end_date (2026-11-08) and 2026-12-20
    expect(AppointmentSlot::query()
        ->where('appointment_schedule_id', $schedule->id)
        ->whereDate('slot_date', '>', '2026-11-08')
        ->whereDate('slot_date', '<', '2026-12-21')
        ->count())->toBe(0);

    // 5 weekdays (Mon–Fri Dec 21–25) created
    expect(AppointmentSlot::query()
        ->where('appointment_schedule_id', $schedule->id)
        ->whereBetween('slot_date', ['2026-12-21', '2026-12-27'])
        ->count())->toBe(5);
});

it('detects consulting room conflict on renewal, exposes alternative room, blocks conflicting renew, and succeeds with override', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 09:00:00', config('app.clinic_timezone', 'America/Caracas')));

    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Medicina Interna');
    $altSpace = FacilitySpace::factory()->office()->create([
        'branch_floor_id' => $hierarchy['floor']->id,
        'name' => 'Consultorio Alternativo B',
        'code' => 'C-ALT',
        'is_active' => true,
        'is_bookable' => true,
    ]);
    $otherDoctor = Doctor::factory()->create(['is_active' => true]);
    $hierarchy['healthCenter']->doctors()->syncWithoutDetaching([$otherDoctor->id]);
    $hierarchy['branch']->doctors()->syncWithoutDetaching([$otherDoctor->id]);
    $otherDoctor->specialties()->sync([$hierarchy['specialty']->id]);
    DoctorBranchSpecialty::query()->firstOrCreate([
        'doctor_id' => $otherDoctor->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
    ]);

    // Doctor A schedule: Dec 21–27 in space A
    $this->actingAs($admin)->post('/dashboard/superusuario/appointment-organizer/schedules', [
        'name' => 'Agenda Doc A',
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $hierarchy['doctor']->id,
        'facility_space_id' => $hierarchy['space']->id,
        'period_type' => SchedulePeriod::Weekly->value,
        'start_date' => '2026-12-21',
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'patients_per_hour' => 1,
        'visibility' => SlotVisibility::Public->value,
        'work_days' => [1],
    ])->assertRedirect();

    $scheduleA = AppointmentSchedule::query()->where('doctor_id', $hierarchy['doctor']->id)->firstOrFail();

    // Doctor B takes space A during Doc A's next period (Dec 28)
    $this->actingAs($admin)->post('/dashboard/superusuario/appointment-organizer/schedules', [
        'name' => 'Agenda Doc B',
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $otherDoctor->id,
        'facility_space_id' => $hierarchy['space']->id,
        'period_type' => SchedulePeriod::Weekly->value,
        'start_date' => '2026-12-28',
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'patients_per_hour' => 1,
        'visibility' => SlotVisibility::Public->value,
        'work_days' => [1],
    ])->assertRedirect();

    // Renewable preview flags conflict and offers altSpace
    $this->actingAs($admin)
        ->getJson("/dashboard/superusuario/appointment-organizer/schedules/renewable?doctor_id={$hierarchy['doctor']->id}")
        ->assertOk()
        ->assertJsonPath('schedules.0.canRenew', false)
        ->assertJsonPath('schedules.0.availableAlternativeRooms.0.facilitySpaceId', $altSpace->id);

    // Renewal without alternative room fails
    $this->actingAs($admin)
        ->patch("/dashboard/superusuario/appointment-organizer/schedules/{$scheduleA->id}/renew")
        ->assertSessionHasErrors('consulting_room_id');

    // Renewal with alternative room succeeds
    $this->actingAs($admin)
        ->patch("/dashboard/superusuario/appointment-organizer/schedules/{$scheduleA->id}/renew", [
            'facility_space_id' => $altSpace->id,
        ])
        ->assertRedirect();

    $scheduleA->refresh();
    expect($scheduleA->facility_space_id)->toBe($altSpace->id)
        ->and($scheduleA->start_date->toDateString())->toBe('2026-12-28')
        ->and($scheduleA->end_date->toDateString())->toBe('2027-01-03');
});

it('forbids renewing schedules without appointment-organizer.update permission', function (): void {
    $module = Module::query()->firstOrCreate(
        ['name' => 'appointment-organizer'],
        ['display_name' => 'Organizador de Citas']
    );
    $readPermission = Permission::query()->firstOrCreate(
        ['slug' => 'appointment-organizer.read'],
        ['name' => 'Read', 'module' => 'appointment-organizer']
    );
    $role = Role::query()->firstOrCreate(['slug' => 'solo_lectura_agenda'], ['name' => 'Solo Lectura Agenda']);
    DB::table('roles_modules')->insertOrIgnore([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('roles_modules_permissions')->insertOrIgnore([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'permission_id' => $readPermission->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $reader = User::factory()->create(['active_role_id' => $role->id]);
    $reader->roles()->sync([$role->id]);

    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Dermatología');
    $this->actingAs($admin)->post('/dashboard/superusuario/appointment-organizer/schedules', [
        'name' => 'Agenda Derm',
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $hierarchy['doctor']->id,
        'facility_space_id' => $hierarchy['space']->id,
        'period_type' => SchedulePeriod::Daily->value,
        'start_date' => '2026-12-21',
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '09:00',
        'patients_per_hour' => 1,
        'visibility' => SlotVisibility::Public->value,
        'work_days' => [1],
    ])->assertRedirect();

    $schedule = AppointmentSchedule::query()->firstOrFail();

    $this->actingAs($reader)
        ->getJson('/dashboard/solo_lectura_agenda/appointment-organizer/schedules/renewable')
        ->assertForbidden();

    $this->actingAs($reader)
        ->patch("/dashboard/solo_lectura_agenda/appointment-organizer/schedules/{$schedule->id}/renew")
        ->assertForbidden();
});

it('enriches weekly schedule slots with doctor short names, patient demographics, and checked-in arrival turns', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-30 09:00:00', config('app.clinic_timezone', 'America/Caracas')));

    $admin = createOrganizerSuperuser();
    $hierarchy = createScheduleHierarchy('Neurología');

    $doctorUser = User::query()->findOrFail($hierarchy['doctor']->user_id);
    $doctorUser->update(['name' => 'Alejandro José Herrera Castillo']);
    $hierarchy['doctor']->update(['professional_prefix' => DoctorPrefix::Dr]);
    UsersProfile::factory()->create([
        'user_id' => $doctorUser->id,
        'first_name' => 'Alejandro José',
        'last_name' => 'Herrera Castillo',
        'gender' => Gender::Male,
        'birth_date' => '1982-05-14',
    ]);

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Neurología Semanal',
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $hierarchy['doctor']->id,
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => '2026-12-28',
        'end_date' => '2027-01-03',
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'work_days' => [1, 2, 3],
        'is_active' => true,
    ]);

    $checkedInSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $hierarchy['doctor']->id,
        'slot_date' => '2026-12-30',
        'start_time' => '08:00',
        'end_time' => '08:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    $futureSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $hierarchy['doctor']->id,
        'slot_date' => '2026-12-30',
        'start_time' => '09:00',
        'end_time' => '09:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Private,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    $adultUser = User::factory()->create(['name' => 'Roberto Carlos Torres Vega']);
    UsersProfile::factory()->create([
        'user_id' => $adultUser->id,
        'first_name' => 'Roberto Carlos',
        'last_name' => 'Torres Vega',
        'gender' => Gender::Male,
        'birth_date' => '1990-02-10',
    ]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $adultUser->id,
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $hierarchy['doctor']->id,
        'appointment_slot_id' => $checkedInSlot->id,
        'appointment_date' => '2026-12-30',
        'appointment_time' => '08:00',
        'status' => AppointmentBookingStatus::WaitingAttention->value,
        'arrival_order' => 1,
        'checked_in_at' => now(),
    ]);

    $pediatricUser = User::factory()->create(['name' => 'Lucía Fernanda Gómez Pérez']);
    UsersProfile::factory()->create([
        'user_id' => $pediatricUser->id,
        'first_name' => 'Lucía Fernanda',
        'last_name' => 'Gómez Pérez',
        'gender' => Gender::Female,
        'birth_date' => '2018-06-20',
    ]);

    AppointmentBooking::factory()->create([
        'patient_user_id' => $pediatricUser->id,
        'health_center_id' => $hierarchy['healthCenter']->id,
        'ambulatory_id' => $hierarchy['branch']->id,
        'medical_specialty_id' => $hierarchy['specialty']->id,
        'doctor_id' => $hierarchy['doctor']->id,
        'appointment_slot_id' => $futureSlot->id,
        'appointment_date' => '2026-12-30',
        'appointment_time' => '09:00',
        'status' => AppointmentBookingStatus::Confirmed->value,
        'arrival_order' => 4,
        'checked_in_at' => null,
    ]);

    $this->actingAs($admin)
        ->get("/appointment-organizer?doctor_id={$hierarchy['doctor']->id}&personal=1&view=weekly&date=2026-12-30")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('focusedDoctor.displayName', 'Dr. Alejandro José Herrera Castillo')
            ->where('focusedDoctor.shortName', 'Dr. Alejandro Herrera')
            ->has('calendar.slots', 2)
            ->where('calendar.slots.0.doctorShortName', 'Dr. Alejandro Herrera')
            ->where('calendar.slots.0.patientShortName', 'Roberto Torres')
            ->where('calendar.slots.0.patientSex', 'M')
            ->where('calendar.slots.0.patientAgeGroup', 'adult')
            ->where('calendar.slots.0.arrivalTurn', 1)
            ->where('calendar.slots.1.doctorShortName', 'Dr. Alejandro Herrera')
            ->where('calendar.slots.1.patientShortName', 'Lucía Gómez')
            ->where('calendar.slots.1.patientSex', 'F')
            ->where('calendar.slots.1.patientAgeGroup', 'pediatric')
            ->where('calendar.slots.1.arrivalTurn', null)
        );
});
