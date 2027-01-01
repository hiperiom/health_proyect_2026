<?php

use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\Gender;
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
use App\Models\DoctorBranchSpecialty;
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

beforeEach(function (): void {
    HealthCenter::query()->update(['is_active' => false]);
});

function ensureAssistanceDirectoryModuleAssigned(string $roleSlug, string $roleName): Role
{
    $module = Module::query()->firstOrCreate(
        ['name' => 'assistance-directory'],
        ['display_name' => 'Directorio Asistencial', 'type' => ModuleType::Query->value],
    );
    $permission = Permission::query()->firstOrCreate(
        ['slug' => 'assistance-directory.read'],
        ['name' => 'View', 'module' => 'assistance-directory'],
    );
    $role = Role::query()->firstOrCreate(
        ['slug' => $roleSlug],
        ['name' => $roleName],
    );

    DB::table('roles_modules')->insertOrIgnore([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('roles_modules_permissions')->insertOrIgnore([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'permission_id' => $permission->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $role;
}

function createAssistanceDirectoryUser(HealthCenter $center, Ambulatory $branch): User
{
    $role = ensureAssistanceDirectoryModuleAssigned('asistencial', 'Asistencial');

    $user = User::factory()->create([
        'active_role_id' => $role->id,
        'active_health_center_id' => $center->id,
        'active_ambulatory_id' => $branch->id,
    ]);
    $user->roles()->sync([$role->id]);

    return $user;
}

function createAssistanceDirectorySuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario'],
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

function createBranchDoctor(
    HealthCenter $center,
    Ambulatory $branch,
    array $specialties,
    string $firstName,
    string $lastName,
    string $gender = 'M',
): Doctor {
    $user = User::factory()->create(['name' => "{$firstName} {$lastName}"]);
    UsersProfile::factory()->create([
        'user_id' => $user->id,
        'first_name' => $firstName,
        'last_name' => $lastName,
        'gender' => $gender,
    ]);

    $doctor = Doctor::factory()->create([
        'user_id' => $user->id,
        'is_active' => true,
    ]);
    $doctor->healthCenters()->sync([$center->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    $doctor->specialties()->sync(collect($specialties)->pluck('id')->all());

    return $doctor;
}

it('redirects guests away from assistance-directory routes', function (): void {
    $this->get('/dashboard/asistencial/assistance-directory')->assertRedirect('/login');
    $this->get('/dashboard/asistencial/assistance-directory/doctors/1/turns?medical_specialty_id=1')->assertRedirect('/login');
});

it('forbids roles without access and rejects write methods on read-only module', function (): void {
    Module::query()->firstOrCreate(
        ['name' => 'assistance-directory'],
        ['display_name' => 'Directorio Asistencial', 'type' => ModuleType::Query->value],
    );
    $unauthorizedRole = Role::query()->firstOrCreate(
        ['slug' => 'rol-sin-directorio-asistencial'],
        ['name' => 'Sin Acceso'],
    );
    $unauthorizedUser = User::factory()->create(['active_role_id' => $unauthorizedRole->id]);
    $unauthorizedUser->roles()->sync([$unauthorizedRole->id]);

    $this->actingAs($unauthorizedUser)
        ->get('/dashboard/rol-sin-directorio-asistencial/assistance-directory')
        ->assertForbidden();

    $center = HealthCenter::factory()->create();
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id]);
    $assistant = createAssistanceDirectoryUser($center, $branch);

    $this->actingAs($assistant)
        ->post('/dashboard/asistencial/assistance-directory', [])
        ->assertStatus(405);
});

it('shows only specialties associated with the active branch and blocks cross-branch IDOR', function (): void {
    $center = HealthCenter::factory()->create(['name' => 'Centro Central']);
    $branchA = Ambulatory::factory()->create(['health_center_id' => $center->id, 'name' => 'Sucursal Norte']);
    $branchB = Ambulatory::factory()->create(['health_center_id' => $center->id, 'name' => 'Sucursal Sur']);

    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $dermatology = MedicalSpecialty::factory()->create(['name' => 'Dermatología']);
    $branchA->medicalSpecialties()->sync([$cardiology->id]);
    $branchB->medicalSpecialties()->sync([$dermatology->id]);

    $assistant = createAssistanceDirectoryUser($center, $branchA);

    $this->actingAs($assistant)
        ->get('/dashboard/asistencial/assistance-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'specialties')
            ->where('branch.id', $branchA->id)
            ->where('canSwitchBranch', false)
            ->has('specialties', 1)
            ->where('specialties.0.id', $cardiology->id)
        );

    $this->actingAs($assistant)
        ->get("/dashboard/asistencial/assistance-directory?ambulatory_id={$branchB->id}")
        ->assertForbidden();

    $this->actingAs($assistant)
        ->get("/dashboard/asistencial/assistance-directory?medical_specialty_id={$dermatology->id}")
        ->assertNotFound();
});

it('lists branch specialty doctors respecting overrides and including doctors without agenda', function (): void {
    $clinicToday = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))->toDateString();
    $center = HealthCenter::factory()->create();
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id]);
    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $pediatrics = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);
    $branch->medicalSpecialties()->sync([$cardiology->id, $pediatrics->id]);

    $doctorWithAgenda = createBranchDoctor($center, $branch, [$cardiology], 'Carlos', 'Pérez', Gender::Male->value);
    $doctorNoAgenda = createBranchDoctor($center, $branch, [$cardiology], 'Elena', 'Rojas', Gender::Female->value);
    $overriddenDoctor = createBranchDoctor($center, $branch, [$cardiology, $pediatrics], 'Miguel', 'Soto', Gender::Male->value);

    // Override restricts Miguel Soto to Pediatrics only at this branch.
    DoctorBranchSpecialty::query()->create([
        'doctor_id' => $overriddenDoctor->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $pediatrics->id,
    ]);

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Cardio Mañana',
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $doctorWithAgenda->id,
        'consulting_room' => 'Consultorio 101',
        'period_type' => SchedulePeriod::Daily->value,
        'start_date' => $clinicToday,
        'end_date' => $clinicToday,
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $doctorWithAgenda->id,
        'consulting_room' => 'Consultorio 101',
        'slot_date' => $clinicToday,
        'start_time' => '08:00',
        'end_time' => '09:00',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 2,
        'status' => SlotStatus::Available->value,
    ]);

    $assistant = createAssistanceDirectoryUser($center, $branch);

    $this->actingAs($assistant)
        ->get("/dashboard/asistencial/assistance-directory?medical_specialty_id={$cardiology->id}&date={$clinicToday}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->has('items.data', 2)
            ->where('items.data.0.id', $doctorWithAgenda->id)
            ->where('items.data.0.hasAgenda', true)
            ->where('items.data.0.totalCapacity', 2)
            ->where('items.data.0.remainingCount', 2)
            ->where('items.data.1.id', $doctorNoAgenda->id)
            ->where('items.data.1.hasAgenda', false)
            ->where('items.data.1.totalCapacity', 0)
        );

    $this->actingAs($assistant)
        ->getJson("/dashboard/asistencial/assistance-directory/doctors/{$overriddenDoctor->id}/turns?medical_specialty_id={$cardiology->id}&date={$clinicToday}")
        ->assertNotFound();
});

it('returns active and completed bookings with exact remaining empty slots across public and private slots', function (): void {
    $date = '2026-12-22';
    $center = HealthCenter::factory()->create();
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id]);
    $otherBranch = Ambulatory::factory()->create(['health_center_id' => $center->id]);
    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $branch->medicalSpecialties()->sync([$cardiology->id]);

    $doctor = createBranchDoctor($center, $branch, [$cardiology], 'Ana', 'Gómez', Gender::Female->value);

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda Cardio',
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 204',
        'period_type' => SchedulePeriod::Daily->value,
        'start_date' => $date,
        'end_date' => $date,
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '10:00',
        'patients_per_hour' => 3,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [1, 2, 3, 4, 5, 6, 7],
        'is_active' => true,
    ]);

    $publicSlot = AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 204',
        'slot_date' => $date,
        'start_time' => '08:00',
        'end_time' => '09:00',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'visibility' => SlotVisibility::Public->value,
        'capacity' => 3,
        'status' => SlotStatus::Available->value,
    ]);

    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 204',
        'slot_date' => $date,
        'start_time' => '09:00',
        'end_time' => '10:00',
        'slot_type' => SlotType::Attention->value,
        'appointment_modality' => AppointmentModality::Video->value,
        'visibility' => SlotVisibility::Private->value,
        'capacity' => 2,
        'status' => SlotStatus::Available->value,
    ]);

    $includedStatuses = [
        AppointmentBookingStatus::PendingConfirmation->value,
        AppointmentBookingStatus::Confirmed->value,
        AppointmentBookingStatus::Completed->value,
    ];

    foreach ($includedStatuses as $idx => $status) {
        $patient = User::factory()->create(['name' => "Paciente {$idx}"]);
        AppointmentBooking::factory()->create([
            'patient_user_id' => $patient->id,
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $cardiology->id,
            'doctor_id' => $doctor->id,
            'appointment_slot_id' => $idx < 2 ? $publicSlot->id : null,
            'appointment_date' => $date,
            'appointment_time' => '08:'.str_pad((string) ($idx * 15), 2, '0', STR_PAD_LEFT),
            'status' => $status,
        ]);
    }

    // Excluded bookings (cancelled & expired) must not occupy turns.
    foreach ([AppointmentBookingStatus::Cancelled->value, AppointmentBookingStatus::Expired->value] as $status) {
        AppointmentBooking::factory()->create([
            'health_center_id' => $center->id,
            'ambulatory_id' => $branch->id,
            'medical_specialty_id' => $cardiology->id,
            'doctor_id' => $doctor->id,
            'appointment_date' => $date,
            'appointment_time' => '09:30',
            'status' => $status,
        ]);
    }

    $assistant = createAssistanceDirectoryUser($center, $branch);

    $this->actingAs($assistant)
        ->getJson("/dashboard/asistencial/assistance-directory/doctors/{$doctor->id}/turns?medical_specialty_id={$cardiology->id}&date={$date}")
        ->assertOk()
        ->assertJsonPath('hasAgenda', true)
        ->assertJsonPath('summary.bookedCount', 3)
        ->assertJsonPath('summary.totalCapacity', 5)
        ->assertJsonPath('summary.remainingCount', 2)
        ->assertJsonCount(3, 'patients')
        ->assertJsonCount(2, 'emptySlots');

    $this->actingAs($assistant)
        ->getJson("/dashboard/asistencial/assistance-directory/doctors/{$doctor->id}/turns?ambulatory_id={$otherBranch->id}&medical_specialty_id={$cardiology->id}&date={$date}")
        ->assertForbidden();
});

it('falls back to schedule capacity and respects non-working days when no slots exist', function (): void {
    $workingDate = '2026-12-23'; // Wednesday
    $holidayDate = '2026-12-25'; // Friday

    $center = HealthCenter::factory()->create();
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id]);
    $neurology = MedicalSpecialty::factory()->create(['name' => 'Neurología']);
    $branch->medicalSpecialties()->sync([$neurology->id]);

    $doctor = createBranchDoctor($center, $branch, [$neurology], 'Luis', 'Vargas', Gender::Male->value);

    AppointmentSchedule::query()->create([
        'name' => 'Neuro Mañana',
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $neurology->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 302',
        'period_type' => SchedulePeriod::Daily->value,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-31',
        'shift_preset' => ScheduleShiftPreset::Morning->value,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'break_start_time' => '10:00',
        'break_end_time' => '11:00',
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public->value,
        'appointment_modality' => AppointmentModality::InPerson->value,
        'work_days' => [1, 2, 3, 4, 5],
        'is_active' => true,
    ]);

    NonWorkingDay::query()->create([
        'date' => $holidayDate,
        'title' => 'Navidad',
        'type' => NonWorkingDayType::Holiday->value,
        'is_recurring' => false,
    ]);

    $assistant = createAssistanceDirectoryUser($center, $branch);

    // 4h total - 1h break = 3h * 2 patients/hour = 6 total turns.
    $this->actingAs($assistant)
        ->getJson("/dashboard/asistencial/assistance-directory/doctors/{$doctor->id}/turns?medical_specialty_id={$neurology->id}&date={$workingDate}")
        ->assertOk()
        ->assertJsonPath('hasAgenda', true)
        ->assertJsonPath('summary.totalCapacity', 6)
        ->assertJsonPath('summary.bookedCount', 0)
        ->assertJsonPath('summary.remainingCount', 6)
        ->assertJsonCount(6, 'emptySlots');

    $this->actingAs($assistant)
        ->getJson("/dashboard/asistencial/assistance-directory/doctors/{$doctor->id}/turns?medical_specialty_id={$neurology->id}&date={$holidayDate}")
        ->assertOk()
        ->assertJsonPath('hasAgenda', false)
        ->assertJsonPath('nonWorkingDayTitle', 'Navidad')
        ->assertJsonPath('summary.totalCapacity', 0)
        ->assertJsonCount(0, 'emptySlots');
});

it('allows superusers to switch between active branches', function (): void {
    $center = HealthCenter::factory()->create();
    $branchA = Ambulatory::factory()->create(['health_center_id' => $center->id, 'name' => 'Sede A']);
    $branchB = Ambulatory::factory()->create(['health_center_id' => $center->id, 'name' => 'Sede B']);

    $specA = MedicalSpecialty::factory()->create(['name' => 'Oftalmología']);
    $specB = MedicalSpecialty::factory()->create(['name' => 'Traumatología']);
    $branchA->medicalSpecialties()->sync([$specA->id]);
    $branchB->medicalSpecialties()->sync([$specB->id]);

    $superuser = createAssistanceDirectorySuperuser();

    $this->actingAs($superuser)
        ->get("/dashboard/superusuario/assistance-directory?ambulatory_id={$branchB->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'specialties')
            ->where('branch.id', $branchB->id)
            ->where('canSwitchBranch', true)
            ->has('availableBranches', 2)
            ->has('specialties', 1)
            ->where('specialties.0.id', $specB->id)
        );
});
