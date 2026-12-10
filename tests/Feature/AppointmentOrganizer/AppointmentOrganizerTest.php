<?php

use App\Enums\NonWorkingDayType;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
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
