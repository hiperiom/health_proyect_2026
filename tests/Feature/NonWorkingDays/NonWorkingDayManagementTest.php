<?php

use App\Enums\AppointmentModality;
use App\Enums\NonWorkingDayType;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\DoctorBranchSpecialty;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\NonWorkingDay;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\NonWorkingDaySeeder;
use Inertia\Testing\AssertableInertia as Assert;

function createNonWorkingDaysUser(string $roleSlug, array $permissionSlugs = []): User
{
    $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $role->id,
    ]);
    $user->roles()->sync([$role->id]);

    if ($permissionSlugs !== []) {
        $module = Module::query()->where('name', 'non-working-days')->firstOrFail();
        $role->modules()->syncWithoutDetaching([$module->id]);

        $permissionIds = Permission::query()
            ->where('module', 'non-working-days')
            ->whereIn('slug', $permissionSlugs)
            ->pluck('id')
            ->all();

        foreach ($permissionIds as $permissionId) {
            $role->modulePermissions()->syncWithoutDetaching([
                $permissionId => ['module_id' => $module->id],
            ]);
        }
    }

    return $user;
}

it('redirects guests away from non-working days routes', function (): void {
    $this->get('/non-working-days')->assertRedirect('/login');
    $this->post('/non-working-days', [])->assertRedirect('/login');
    $this->patch('/non-working-days/1', [])->assertRedirect('/login');
    $this->delete('/non-working-days/1')->assertRedirect('/login');
});

it('forbids roles without non-working-days module access', function (): void {
    $this->seed(DatabaseSeeder::class);

    $doctor = createNonWorkingDaysUser('doctor');
    $patient = createNonWorkingDaysUser('paciente');

    $this->actingAs($doctor)
        ->get('/non-working-days')
        ->assertForbidden();

    $this->actingAs($patient)
        ->post('/non-working-days', [
            'date' => '2026-12-25',
            'title' => 'Navidad',
            'type' => NonWorkingDayType::Holiday->value,
        ])
        ->assertForbidden();
});

it('allows read-only role to view non-working days without permitting mutations', function (): void {
    $this->seed(DatabaseSeeder::class);

    $nurse = createNonWorkingDaysUser('enfermeria', ['non-working-days.read']);
    $day = NonWorkingDay::factory()->create([
        'date' => '2026-11-18',
        'title' => 'Día de Consulta Lectura',
        'type' => NonWorkingDayType::Holiday->value,
    ]);

    $this->actingAs($nurse)
        ->get('/non-working-days?search=Consulta%20Lectura')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('non_working_days/Index')
            ->where('can.create', false)
            ->where('can.update', false)
            ->where('can.delete', false)
            ->has('items.data', 1)
            ->where('items.data.0.title', 'Día de Consulta Lectura')
        );

    $this->actingAs($nurse)
        ->post('/non-working-days', [
            'date' => '2026-12-31',
            'title' => 'Fin de Año',
            'type' => NonWorkingDayType::Holiday->value,
        ])
        ->assertForbidden();

    $this->actingAs($nurse)
        ->patch("/non-working-days/{$day->id}", [
            'date' => '2026-12-25',
            'title' => 'Editado',
            'type' => NonWorkingDayType::Holiday->value,
        ])
        ->assertForbidden();

    $this->actingAs($nurse)
        ->delete("/non-working-days/{$day->id}")
        ->assertForbidden();
});

it('allows superuser and administrator to create, filter, update, and delete non-working days while preserving booked slots', function (string $roleSlug): void {
    $this->seed(DatabaseSeeder::class);

    $actor = createNonWorkingDaysUser($roleSlug);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);
    $doctor = Doctor::factory()->create(['is_active' => true]);
    $doctor->specialties()->sync([$specialty->id]);

    $availableSlot = AppointmentSlot::query()->create([
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'slot_date' => '2026-12-21',
        'start_time' => '08:00',
        'end_time' => '08:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Available->value,
    ]);

    $bookedSlot = AppointmentSlot::query()->create([
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'slot_date' => '2026-12-21',
        'start_time' => '09:00',
        'end_time' => '09:30',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 1,
        'status' => SlotStatus::Booked->value,
        'patient_name' => 'Paciente Reservado',
    ]);

    $baselineTotal = NonWorkingDay::query()->count();
    $baselineHolidays = NonWorkingDay::query()->where('type', NonWorkingDayType::Holiday->value)->count();
    $baselineRecurring = NonWorkingDay::query()->where('is_recurring', true)->count();

    // 1. Create with clear_existing_slots = true
    $this->actingAs($actor)
        ->from('/non-working-days')
        ->post('/non-working-days', [
            'date' => '2026-12-21',
            'title' => 'Jornada de Desinfección',
            'type' => NonWorkingDayType::AdministrativeBlock->value,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'is_recurring' => false,
            'clear_existing_slots' => true,
            'notes' => 'Cierre temporal del ala norte',
        ])
        ->assertRedirect('/non-working-days');

    expect(AppointmentSlot::query()->find($availableSlot->id))->toBeNull()
        ->and(AppointmentSlot::query()->find($bookedSlot->id))->not->toBeNull();

    $created = NonWorkingDay::query()->where('title', 'Jornada de Desinfección')->firstOrFail();

    // Seed a second record to test filters
    NonWorkingDay::factory()->recurring()->create([
        'date' => '2026-08-15',
        'title' => 'Aniversario Clínico',
        'type' => NonWorkingDayType::Holiday->value,
    ]);

    // 2. Search and filter
    $this->actingAs($actor)
        ->get('/non-working-days?search=Desinfecci%C3%B3n&type=administrative_block&scope=doctor&recurring=single')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('non_working_days/Index')
            ->where('can.create', true)
            ->where('can.update', true)
            ->where('can.delete', true)
            ->where('stats.total', $baselineTotal + 2)
            ->where('stats.administrativeBlocks', 1)
            ->where('stats.holidays', $baselineHolidays + 1)
            ->where('stats.recurringCount', $baselineRecurring + 1)
            ->has('items.data', 1)
            ->where('items.data.0.id', $created->id)
            ->where('items.data.0.notes', 'Cierre temporal del ala norte')
        );

    // 3. Update
    $this->actingAs($actor)
        ->from('/non-working-days')
        ->patch("/non-working-days/{$created->id}", [
            'date' => '2026-12-22',
            'title' => 'Vacaciones del Especialista',
            'type' => NonWorkingDayType::MedicalVacation->value,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'is_recurring' => true,
            'clear_existing_slots' => false,
            'notes' => 'Reprogramado para el día 22',
        ])
        ->assertRedirect('/non-working-days');

    $created->refresh();
    expect($created->date->toDateString())->toBe('2026-12-22')
        ->and($created->title)->toBe('Vacaciones del Especialista')
        ->and($created->type)->toBe(NonWorkingDayType::MedicalVacation)
        ->and($created->is_recurring)->toBeTrue();

    // 4. Delete
    $this->actingAs($actor)
        ->from('/non-working-days')
        ->delete("/non-working-days/{$created->id}")
        ->assertRedirect('/non-working-days');

    $this->assertDatabaseMissing('non_working_days', ['id' => $created->id]);
})->with([Role::SUPERUSER_SLUG, 'administrador']);

it('validates non-working day payload strictly', function (): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createNonWorkingDaysUser(Role::SUPERUSER_SLUG);

    $this->actingAs($superuser)
        ->from('/non-working-days')
        ->post('/non-working-days', [
            'date' => 'not-a-date',
            'title' => '',
            'type' => 'invalid_type',
            'medical_specialty_id' => 999999,
            'doctor_id' => 999999,
        ])
        ->assertRedirect('/non-working-days')
        ->assertSessionHasErrors([
            'date',
            'title',
            'type',
            'medical_specialty_id',
            'doctor_id',
        ]);
});

it('propagates non-working days created in configuration to the appointment organizer for read-only consultation and schedule skipping', function (): void {
    $this->seed(DatabaseSeeder::class);

    $superuser = createNonWorkingDaysUser(Role::SUPERUSER_SLUG);
    $healthCenter = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create([
        'health_center_id' => $healthCenter->id,
        'is_active' => true,
    ]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna', 'is_active' => true]);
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

    $this->actingAs($superuser)
        ->post('/non-working-days', [
            'date' => '2026-12-16',
            'title' => 'Feriado Institucional',
            'type' => NonWorkingDayType::Holiday->value,
        ])
        ->assertRedirect();

    $this->actingAs($superuser)
        ->get('/appointment-organizer?view=weekly&date=2026-12-14')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('calendar.nonWorkingDays', fn ($days): bool => collect($days)->pluck('title')->contains('Feriado Institucional'))
        );

    $this->actingAs($superuser)
        ->post('/appointment-organizer/schedules', [
            'name' => 'Agenda Semanal Con Feriado',
            'health_center_id' => $healthCenter->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $specialty->id,
            'doctor_id' => $doctor->id,
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => '2026-12-14',
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'patients_per_hour' => 1,
            'visibility' => SlotVisibility::Public->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertRedirect();

    $schedule = AppointmentSchedule::query()->where('name', 'Agenda Semanal Con Feriado')->firstOrFail();

    expect($schedule->slots()->whereDate('slot_date', '2026-12-16')->count())->toBe(0)
        ->and($schedule->slots()->count())->toBe(8);
});

it('seeds all 14 official Venezuelan non-working days idempotently including next year movable Carnival and Holy Week dates', function (): void {
    $this->seed(NonWorkingDaySeeder::class);

    // 10 recurring fixed holidays + 4 movable for current year + 4 movable for next year = 18
    expect(NonWorkingDay::query()->count())->toBe(18)
        ->and(NonWorkingDay::query()->where('is_recurring', true)->count())->toBe(10)
        ->and(NonWorkingDay::query()->where('is_recurring', false)->count())->toBe(8)
        ->and(NonWorkingDay::query()->where('type', NonWorkingDayType::Holiday->value)->count())->toBe(18);

    // Re-running the seeder must not duplicate rows
    $this->seed(NonWorkingDaySeeder::class);
    expect(NonWorkingDay::query()->count())->toBe(18);

    // Verify exact 2026 movable dates (Easter Sunday 2026 is April 5)
    $holidays2026 = collect(NonWorkingDaySeeder::holidaysForYear(2026))
        ->pluck('date', 'title')
        ->all();

    expect($holidays2026)->toMatchArray([
        'Año Nuevo' => '2026-01-01',
        'Lunes de Carnaval' => '2026-02-16',
        'Martes de Carnaval' => '2026-02-17',
        'Jueves Santo' => '2026-04-02',
        'Viernes Santo' => '2026-04-03',
        'Declaración de la Independencia' => '2026-04-19',
        'Día del Trabajador' => '2026-05-01',
        'Batalla de Carabobo' => '2026-06-24',
        'Día de la Independencia' => '2026-07-05',
        'Natalicio del Libertador Simón Bolívar' => '2026-07-24',
        'Día de la Resistencia Indígena' => '2026-10-12',
        'Víspera de Navidad' => '2026-12-24',
        'Navidad' => '2026-12-25',
        'Fin de Año' => '2026-12-31',
    ]);

    // Verify exact 2027 dates (Easter Sunday 2027 is March 28)
    $holidays2027 = collect(NonWorkingDaySeeder::holidaysForYear(2027))
        ->pluck('date', 'title')
        ->all();

    expect($holidays2027)->toMatchArray([
        'Año Nuevo' => '2027-01-01',
        'Lunes de Carnaval' => '2027-02-08',
        'Martes de Carnaval' => '2027-02-09',
        'Jueves Santo' => '2027-03-25',
        'Viernes Santo' => '2027-03-26',
        'Declaración de la Independencia' => '2027-04-19',
        'Día del Trabajador' => '2027-05-01',
        'Batalla de Carabobo' => '2027-06-24',
        'Día de la Independencia' => '2027-07-05',
        'Natalicio del Libertador Simón Bolívar' => '2027-07-24',
        'Día de la Resistencia Indígena' => '2027-10-12',
        'Víspera de Navidad' => '2027-12-24',
        'Navidad' => '2027-12-25',
        'Fin de Año' => '2027-12-31',
    ]);

    $movable2027 = collect(NonWorkingDaySeeder::movableHolidaysForYear(2027))
        ->pluck('date', 'title')
        ->all();

    expect($movable2027)->toBe([
        'Lunes de Carnaval' => '2027-02-08',
        'Martes de Carnaval' => '2027-02-09',
        'Jueves Santo' => '2027-03-25',
        'Viernes Santo' => '2027-03-26',
    ]);
});
