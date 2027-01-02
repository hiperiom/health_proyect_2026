<?php

use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentModality;
use App\Enums\SchedulePeriod;
use App\Enums\ScheduleShiftPreset;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\Ambulatory;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    app(SystemParameterServiceInterface::class)->forgetCache();
});

/**
 * @return array{
 *     center: HealthCenter,
 *     branch: Ambulatory,
 *     specialty: MedicalSpecialty,
 *     doctorUser: User,
 *     doctor: Doctor,
 *     adminUser: User,
 *     schedule: AppointmentSchedule,
 *     slot: AppointmentSlot,
 *     today: string
 * }
 */
function setupDoctorScheduleParamFixture(): array
{
    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Cardiología', 'is_active' => true]);

    $module = Module::query()->firstOrCreate(
        ['name' => 'appointment-organizer'],
        ['display_name' => 'Organizador de Citas', 'type' => 'crud'],
    );

    $permSlugs = [
        'appointment-organizer.read',
        'appointment-organizer.create',
        'appointment-organizer.update',
        'appointment-organizer.delete',
    ];

    $permIds = [];
    foreach ($permSlugs as $slug) {
        $permIds[] = Permission::query()->firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'module' => 'appointment-organizer'],
        )->id;
    }

    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $doctorRole->modules()->syncWithoutDetaching([$module->id]);
    foreach ($permIds as $pid) {
        $doctorRole->modulePermissions()->syncWithoutDetaching([$pid => ['module_id' => $module->id]]);
    }

    $adminRole = Role::query()->firstOrCreate(['slug' => 'administrador'], ['name' => 'Administrador']);
    $adminRole->modules()->syncWithoutDetaching([$module->id]);
    foreach ($permIds as $pid) {
        $adminRole->modulePermissions()->syncWithoutDetaching([$pid => ['module_id' => $module->id]]);
    }

    $doctorUser = User::factory()->create([
        'name' => 'Dr. Luis Mora',
        'email_verified_at' => now(),
        'active_role_id' => $doctorRole->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $doctorUser->roles()->sync([$doctorRole->id]);

    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    $doctor->specialties()->sync([$specialty->id]);

    $adminUser = User::factory()->create([
        'name' => 'Admin Sede',
        'email_verified_at' => now(),
        'active_role_id' => $adminRole->id,
    ]);
    $adminUser->roles()->sync([$adminRole->id]);

    $today = CarbonImmutable::now()->toDateString();

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Cardiología Base',
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $today,
        'end_date' => CarbonImmutable::parse($today)->addDays(6)->toDateString(),
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'appointment_modality' => AppointmentModality::InPerson,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
        'created_by_user_id' => $adminUser->id,
    ]);

    $slot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'slot_date' => $today,
        'start_time' => '08:00',
        'end_time' => '08:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'queue_number' => 1,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    return compact(
        'center',
        'branch',
        'specialty',
        'doctorUser',
        'doctor',
        'adminUser',
        'schedule',
        'slot',
        'today',
    );
}

it('blocks doctor from creating or renewing schedules by default while allowing read and individual slot updates', function (): void {
    $fx = setupDoctorScheduleParamFixture();
    $nextStart = CarbonImmutable::parse($fx['today'])->addDays(14)->toDateString();

    $this->actingAs($fx['doctorUser'])
        ->get('/dashboard/doctor/appointment-organizer')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('appointment_organizer/Index')
            ->where('can.createSchedule', false)
            ->where('can.renewSchedule', false)
            ->where('can.doctorScheduleManagementRestricted', true)
        );

    // Doctor cannot create schedule
    $this->actingAs($fx['doctorUser'])
        ->post('/dashboard/doctor/appointment-organizer/schedules', [
            'name' => 'Intento Agenda Doctor',
            'health_center_id' => $fx['center']->id,
            'ambulatory_id' => $fx['branch']->id,
            'medical_specialty_id' => $fx['specialty']->id,
            'doctor_id' => $fx['doctor']->id,
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => $nextStart,
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertForbidden();

    // Doctor cannot list renewable schedules or renew
    $this->actingAs($fx['doctorUser'])
        ->getJson('/dashboard/doctor/appointment-organizer/schedules/renewable')
        ->assertForbidden();

    $this->actingAs($fx['doctorUser'])
        ->patch("/dashboard/doctor/appointment-organizer/schedules/{$fx['schedule']->id}/renew", [])
        ->assertForbidden();

    // Doctor can still manage individual slots
    $this->actingAs($fx['doctorUser'])
        ->patch("/dashboard/doctor/appointment-organizer/slots/{$fx['slot']->id}", [
            'status' => SlotStatus::Blocked->value,
        ])
        ->assertRedirect();

    expect($fx['slot']->refresh()->status)->toBe(SlotStatus::Blocked);

    $this->actingAs($fx['doctorUser'])
        ->post('/dashboard/doctor/appointment-organizer/slots', [
            'medical_specialty_id' => $fx['specialty']->id,
            'doctor_id' => $fx['doctor']->id,
            'slot_date' => $fx['today'],
            'start_time' => '14:00',
            'end_time' => '14:30',
            'slot_type' => SlotType::Attention->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'visibility' => SlotVisibility::Public->value,
            'status' => SlotStatus::Available->value,
        ])
        ->assertRedirect();
});

it('allows administrator to create and renew schedules even when doctor_can_manage_schedules is disabled', function (): void {
    $fx = setupDoctorScheduleParamFixture();
    $nextStart = CarbonImmutable::parse($fx['today'])->addDays(21)->toDateString();

    $this->actingAs($fx['adminUser'])
        ->get('/dashboard/administrador/appointment-organizer')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.createSchedule', true)
            ->where('can.renewSchedule', true)
            ->where('can.doctorScheduleManagementRestricted', false)
        );

    $this->actingAs($fx['adminUser'])
        ->getJson('/dashboard/administrador/appointment-organizer/schedules/renewable')
        ->assertOk();

    $this->actingAs($fx['adminUser'])
        ->post('/dashboard/administrador/appointment-organizer/schedules', [
            'name' => 'Agenda Admin',
            'health_center_id' => $fx['center']->id,
            'ambulatory_id' => $fx['branch']->id,
            'medical_specialty_id' => $fx['specialty']->id,
            'doctor_id' => $fx['doctor']->id,
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => $nextStart,
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertRedirect();
});

it('allows doctor to create and renew schedules when doctor_can_manage_schedules parameter is enabled', function (): void {
    $fx = setupDoctorScheduleParamFixture();
    $service = app(SystemParameterServiceInterface::class);
    $service->updateDoctorCanManageSchedules(true, $fx['adminUser']);

    $nextStart = CarbonImmutable::parse($fx['today'])->addDays(28)->toDateString();

    $this->actingAs($fx['doctorUser'])
        ->get('/dashboard/doctor/appointment-organizer')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.createSchedule', true)
            ->where('can.renewSchedule', true)
            ->where('can.doctorScheduleManagementRestricted', false)
        );

    $this->actingAs($fx['doctorUser'])
        ->getJson('/dashboard/doctor/appointment-organizer/schedules/renewable')
        ->assertOk();

    $this->actingAs($fx['doctorUser'])
        ->post('/dashboard/doctor/appointment-organizer/schedules', [
            'name' => 'Agenda Doctor Habilitada',
            'health_center_id' => $fx['center']->id,
            'ambulatory_id' => $fx['branch']->id,
            'medical_specialty_id' => $fx['specialty']->id,
            'doctor_id' => $fx['doctor']->id,
            'period_type' => SchedulePeriod::Weekly->value,
            'start_date' => $nextStart,
            'shift_preset' => ScheduleShiftPreset::Morning->value,
            'start_time' => '08:00',
            'end_time' => '12:00',
            'patients_per_hour' => 2,
            'visibility' => SlotVisibility::Public->value,
            'appointment_modality' => AppointmentModality::InPerson->value,
            'work_days' => [1, 2, 3, 4, 5],
        ])
        ->assertRedirect();

    $this->actingAs($fx['doctorUser'])
        ->patch("/dashboard/doctor/appointment-organizer/schedules/{$fx['schedule']->id}/renew", [])
        ->assertRedirect();
});
