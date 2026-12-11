<?php

use App\Enums\ModuleType;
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
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function createDoctorDirectorySuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('redirects guests away from doctor-directory', function (): void {
    $this->get('/doctor-directory')->assertRedirect('/login');
});

it('forbids users whose active role lacks doctor-directory module access', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'doctor-directory'],
        ['display_name' => 'Dashboard Directorio Red de Salud', 'type' => ModuleType::Directory->value]
    );

    $customRole = Role::query()->firstOrCreate(
        ['slug' => 'invitado-sin-directorio'],
        ['name' => 'Invitado']
    );

    $user = User::factory()->create(['active_role_id' => $customRole->id]);
    $user->roles()->sync([$customRole->id]);

    $this->actingAs($user)
        ->get('/doctor-directory')
        ->assertForbidden();
});

it('allows a read-only patient role to browse the center directory but not admin doctors', function (): void {
    $module = Module::query()->firstOrCreate(
        ['name' => 'doctor-directory'],
        ['display_name' => 'Dashboard Directorio Red de Salud', 'type' => ModuleType::Directory->value]
    );
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'doctor-directory.read'],
        ['name' => 'View', 'module' => 'doctor-directory']
    );
    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    DB::table('roles_modules')->insertOrIgnore([
        'role_id' => $patientRole->id,
        'module_id' => $module->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('roles_modules_permissions')->insertOrIgnore([
        'role_id' => $patientRole->id,
        'module_id' => $module->id,
        'permission_id' => $permission->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);
    HealthCenter::factory()->create(['name' => 'Centro de Salud Norte']);

    $this->actingAs($patient)
        ->get('/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor_directory/Index')
            ->where('directoryLevel', 'centers')
            ->has('healthCenters')
        );

    $this->actingAs($patient)
        ->get('/doctors')
        ->assertForbidden();

    $this->actingAs($patient)
        ->post('/doctor-directory', [])
        ->assertStatus(405);
});

it('drills down through health center, branch, and doctor query parameters', function (): void {
    $admin = createDoctorDirectorySuperuser();
    $specialty = MedicalSpecialty::factory()->create(['name' => 'Medicina Interna']);
    $healthCenter = HealthCenter::factory()->create(['name' => 'Centro Médico Norte']);
    $branch = Ambulatory::factory()->create([
        'name' => 'Sucursal Norte',
        'health_center_id' => $healthCenter->id,
    ]);
    $branch->medicalSpecialties()->sync([$specialty->id]);

    $noAgendaUser = User::factory()->create(['name' => 'Dra. Laura Méndez']);
    $noAgendaDoctor = Doctor::factory()->create([
        'user_id' => $noAgendaUser->id,
        'is_active' => true,
    ]);
    $noAgendaDoctor->specialties()->sync([$specialty->id]);
    $noAgendaDoctor->ambulatories()->sync([$branch->id]);

    $doctorUser = User::factory()->create(['name' => 'Dr. Carlos Alberto Ruiz']);
    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'is_active' => true,
    ]);
    $doctor->specialties()->sync([$specialty->id]);
    $doctor->ambulatories()->sync([$branch->id]);

    $otherHealthCenter = HealthCenter::factory()->create(['name' => 'Centro Médico Sur']);
    $otherBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Sur',
        'health_center_id' => $otherHealthCenter->id,
    ]);
    $otherDoctor = Doctor::factory()->create(['is_active' => true]);
    $otherDoctor->ambulatories()->sync([$otherBranch->id]);

    $slotDate = now()->addDays(2)->toDateString();
    $bookedSchedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda ocupada',
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $noAgendaDoctor->id,
        'consulting_room' => 'Consultorio 2',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $slotDate,
        'end_date' => now()->addWeeks(2)->toDateString(),
        'shift_preset' => ScheduleShiftPreset::FullDay,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'break_start_time' => null,
        'break_end_time' => null,
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'work_days' => [2, 4],
        'is_active' => true,
    ]);
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $bookedSchedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $noAgendaDoctor->id,
        'consulting_room' => 'Consultorio 2',
        'slot_date' => $slotDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda de Medicina Interna',
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 1',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $slotDate,
        'end_date' => now()->addWeeks(2)->toDateString(),
        'shift_preset' => ScheduleShiftPreset::FullDay,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'break_start_time' => null,
        'break_end_time' => null,
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'work_days' => [1, 3, 5],
        'is_active' => true,
    ]);
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 1',
        'slot_date' => $slotDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $this->actingAs($admin)
        ->get('/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'centers')
            ->has('healthCenters')
            ->where('items', null)
        );

    $this->actingAs($admin)
        ->get("/doctor-directory?health_center_id={$healthCenter->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'branches')
            ->where('selectedHealthCenter.id', $healthCenter->id)
            ->has('branches', 1)
            ->where('branches.0.id', $branch->id)
        );

    $branchQuery = "health_center_id={$healthCenter->id}&ambulatory_id={$branch->id}";

    $this->actingAs($admin)
        ->get("/doctor-directory?{$branchQuery}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('items.per_page', 9)
            ->has('items.data', 2)
            ->where('items.data.0.id', $doctor->id)
            ->where('items.data.0.hasAgenda', true)
            ->where('items.data.0.bookableSpecialtyId', $specialty->id)
            ->where('items.data.0.attentionDays', [1, 3, 5])
            ->where('items.data.0.practiceLocations.0.healthCenterName', $healthCenter->name)
            ->where('items.data.0.practiceLocations.0.name', $branch->name)
            ->where('items.data.1.id', $noAgendaDoctor->id)
            ->where('items.data.1.hasAgenda', false)
            ->where('items.data.1.attentionDays', [2, 4])
        );

    $this->actingAs($admin)
        ->get("/doctor-directory?{$branchQuery}&doctor_id={$doctor->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctor')
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
        );

    $this->actingAs($admin)
        ->get("/doctor-directory?{$branchQuery}&search=Ruiz&per_page=12")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('items.per_page', 12)
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
        );

    $this->actingAs($admin)
        ->get("/doctor-directory?health_center_id={$healthCenter->id}&ambulatory_id={$otherBranch->id}")
        ->assertNotFound();

    $this->actingAs($admin)
        ->get("/doctor-directory?{$branchQuery}&doctor_id={$otherDoctor->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctor')
            ->has('items.data', 0)
        );
});
