<?php

use App\Enums\AppointmentModality;
use App\Enums\NonWorkingDayType;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\ConsultingRoom;
use App\Models\Doctor;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\NonWorkingDay;
use App\Models\Role;
use App\Models\User;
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

it('enforces mandatory medical specialty and strict maximum of 2 patients per hour', function (): void {
    $admin = createOrganizerSuperuser();
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);

    // Missing specialty fails
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Sin especialidad',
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
        ->assertSessionHasErrors('medical_specialty_id');

    // More than 2 patients per hour fails strictly
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Sobrecarga',
            'medical_specialty_id' => $specialty->id,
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

it('generates weekly Mon-Fri slots with default 8am-4pm schedule, 12pm-1pm break, and skips non-working days', function (): void {
    $admin = createOrganizerSuperuser();
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $doctor = Doctor::factory()->create();

    // Register Wednesday 2026-12-16 as a holiday (non-working day)
    $this->actingAs($admin)
        ->post('/appointment-organizer/non-working-days', [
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
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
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

    expect($schedule->slots()->where('slot_type', SlotType::Attention->value)->count())->toBe(56)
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
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);

    // Create a Saturday-only 1-patient/hour schedule (60-min slots)
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Guardia Sabatina',
            'medical_specialty_id' => $specialty->id,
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

    // Clearing slots when registering a non-working day removes available slots
    $this->actingAs($admin)
        ->post('/appointment-organizer/non-working-days', [
            'date' => '2026-12-19',
            'title' => 'Mantenimiento Eléctrico',
            'type' => NonWorkingDayType::AdministrativeBlock->value,
            'clear_existing_slots' => true,
        ])
        ->assertRedirect();

    expect(AppointmentSlot::query()->whereDate('slot_date', '2026-12-19')->count())->toBe(0);

    $nwd = NonWorkingDay::query()->where('title', 'Mantenimiento Eléctrico')->firstOrFail();
    $this->actingAs($admin)
        ->delete("/appointment-organizer/non-working-days/{$nwd->id}")
        ->assertRedirect();

    $this->assertDatabaseMissing('non_working_days', ['id' => $nwd->id]);
});

it('shows only available consulting rooms for the chosen days/times and blocks double-booking server-side', function (): void {
    $admin = createOrganizerSuperuser();
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);

    $roomA = ConsultingRoom::query()->orderBy('code')->firstOrFail();
    $roomB = ConsultingRoom::query()->orderBy('code')->skip(1)->firstOrFail();

    // 1. Before any schedules, all 10 seeded active consulting rooms are available
    $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-14&period_type=weekly&start_time=08:00&end_time=12:00&work_days=1,2,3,4,5')
        ->assertOk()
        ->assertJsonPath('totalActive', 10)
        ->assertJsonPath('occupiedCount', 0)
        ->assertJsonCount(10, 'rooms');

    // 2. Book roomA for Mon-Fri Morning (08:00-12:00) on week of 2026-12-14
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Cardiología Mañana',
            'medical_specialty_id' => $specialty->id,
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

    // 3. Query overlapping window (09:00-13:00 Mon-Fri): roomA must NOT appear; 9 rooms available, 1 occupied
    $overlappingResponse = $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-14&period_type=weekly&start_time=09:00&end_time=13:00&work_days=1,2,3,4,5')
        ->assertOk()
        ->assertJsonPath('totalActive', 10)
        ->assertJsonPath('occupiedCount', 1)
        ->assertJsonCount(9, 'rooms');

    $availableIds = collect($overlappingResponse->json('rooms'))->pluck('id')->all();
    expect($availableIds)->not->toContain($roomA->id)
        ->and($availableIds)->toContain($roomB->id);

    // 4. Query non-overlapping Afternoon window (13:00-17:00 Mon-Fri): roomA IS available again!
    $afternoonResponse = $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-14&period_type=weekly&start_time=13:00&end_time=17:00&work_days=1,2,3,4,5')
        ->assertOk()
        ->assertJsonPath('occupiedCount', 0)
        ->assertJsonCount(10, 'rooms');

    expect(collect($afternoonResponse->json('rooms'))->pluck('id')->all())->toContain($roomA->id);

    // 5. Query non-overlapping day (Saturday 2026-12-19 morning): roomA IS available!
    $saturdayResponse = $this->actingAs($admin)
        ->getJson('/appointment-organizer/available-consulting-rooms?start_date=2026-12-19&period_type=daily&start_time=08:00&end_time=12:00&work_days=6')
        ->assertOk()
        ->assertJsonPath('occupiedCount', 0)
        ->assertJsonCount(10, 'rooms');

    expect(collect($saturdayResponse->json('rooms'))->pluck('id')->all())->toContain($roomA->id);

    // 6. Server-side validation rejects creating another schedule with roomA on an overlapping window
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Choque Consultorio',
            'medical_specialty_id' => $specialty->id,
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
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna']);
    $doctor = Doctor::factory()->create();

    // 1. Morning schedule (08:00-10:00, 2 patients/hour = 4 numbered turns) with custom modalities per turn number
    $this->actingAs($admin)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Agenda Mixta Mañana',
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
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
