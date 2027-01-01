<?php

use App\Enums\AppointmentModality;
use App\Enums\Gender;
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
use App\Models\DoctorBranchSpecialty;
use App\Models\DoctorTitle;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    // Migrations seed a default active health center; isolate each test's catalog state.
    HealthCenter::query()->update(['is_active' => false]);
});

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
        ['display_name' => 'Directorio Médico', 'type' => ModuleType::Directory->value]
    );

    $customRole = Role::query()->firstOrCreate(
        ['slug' => 'invitado-sin-directorio'],
        ['name' => 'Invitado']
    );

    $user = User::factory()->create(['active_role_id' => $customRole->id]);
    $user->roles()->sync([$customRole->id]);

    $this->actingAs($user)
        ->get('/dashboard/invitado-sin-directorio/doctor-directory')
        ->assertForbidden();
});

function createDoctorDirectoryPatient(): User
{
    $module = Module::query()->firstOrCreate(
        ['name' => 'doctor-directory'],
        ['display_name' => 'Directorio Médico', 'type' => ModuleType::Directory->value]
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

    return $patient;
}

it('allows the patient role to browse doctor-directory while keeping management routes locked', function (): void {
    $patient = createDoctorDirectoryPatient();
    $center = HealthCenter::factory()->create(['name' => 'Centro de Salud Norte']);

    $this->actingAs($patient)
        ->get('/doctor-directory')
        ->assertRedirect('/dashboard/paciente/doctor-directory');

    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'branches')
            ->where('isPatientView', true)
            ->where('selectedHealthCenter.id', $center->id)
            ->where('filters.health_center_id', $center->id)
            ->where('autoSkippedLevels.centers', true)
            ->where('auth.accessibleModules', fn ($mods): bool => collect($mods)->contains('doctor-directory'))
            ->has('healthCenters', 1)
        );

    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctors')
        ->assertForbidden();

    $this->actingAs($patient)
        ->post('/dashboard/paciente/doctor-directory', [])
        ->assertStatus(405);
});

it('drills down through centers, branches, specialties, and doctors with filters and overrides', function (): void {
    $admin = createDoctorDirectorySuperuser();
    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $pediatrics = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);
    $healthCenter = HealthCenter::factory()->create([
        'name' => 'Centro Médico Norte',
        'center_type' => 'clinica',
        'phone' => '0212-555-0101',
    ]);
    $branch = Ambulatory::factory()->create([
        'name' => 'Sucursal Norte',
        'code' => 'NRT-01',
        'health_center_id' => $healthCenter->id,
    ]);
    $branch->medicalSpecialties()->sync([$cardiology->id, $pediatrics->id]);

    $noAgendaUser = User::factory()->create(['name' => 'Laura Méndez']);
    UsersProfile::factory()->create([
        'user_id' => $noAgendaUser->id,
        'first_name' => 'Laura',
        'last_name' => 'Méndez',
        'gender' => Gender::Female->value,
    ]);
    $noAgendaDoctor = Doctor::factory()->create([
        'user_id' => $noAgendaUser->id,
        'is_active' => true,
        'rating_average' => 4.2,
        'rating_count' => 18,
    ]);
    $noAgendaDoctor->specialties()->sync([$cardiology->id]);
    $noAgendaDoctor->ambulatories()->sync([$branch->id]);

    $doctorUser = User::factory()->create(['name' => 'Carlos Alberto Ruiz']);
    UsersProfile::factory()->create([
        'user_id' => $doctorUser->id,
        'first_name' => 'Carlos',
        'last_name' => 'Ruiz',
        'gender' => Gender::Male->value,
    ]);
    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'license_number' => 'MPPS-99881',
        'bio' => '<p>Cardiólogo clínico con experiencia en prevención cardiovascular.</p>',
        'is_active' => true,
        'rating_average' => 4.9,
        'rating_count' => 42,
    ]);
    $doctor->specialties()->sync([$cardiology->id, $pediatrics->id]);
    $doctor->ambulatories()->sync([$branch->id]);
    DoctorTitle::query()->create([
        'doctor_id' => $doctor->id,
        'title' => 'Especialista en Cardiología Clínica',
        'institution' => 'UCV',
        'year' => 2018,
        'is_verified' => true,
        'sort_order' => 1,
    ]);
    // Restrict $doctor exclusively to Cardiology at $branch so they do not appear in Pediatrics.
    DoctorBranchSpecialty::query()->create([
        'doctor_id' => $doctor->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
    ]);

    $otherHealthCenter = HealthCenter::factory()->create(['name' => 'Centro Médico Sur']);
    $otherBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Sur',
        'health_center_id' => $otherHealthCenter->id,
    ]);
    $otherSpecialty = MedicalSpecialty::factory()->create(['name' => 'Dermatología']);
    $otherBranch->medicalSpecialties()->sync([$otherSpecialty->id]);

    $slotDate = now()->addDays(2)->toDateString();
    $bookedSchedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda tarde ocupada',
        'health_center_id' => $healthCenter->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $noAgendaDoctor->id,
        'consulting_room' => 'Consultorio 2',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $slotDate,
        'end_date' => now()->addWeeks(2)->toDateString(),
        'shift_preset' => ScheduleShiftPreset::Afternoon,
        'start_time' => '13:00',
        'end_time' => '17:00',
        'break_start_time' => null,
        'break_end_time' => null,
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'appointment_modality' => AppointmentModality::InPerson,
        'work_days' => [2, 4],
        'is_active' => true,
    ]);
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $bookedSchedule->id,
        'health_center_id' => $healthCenter->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $noAgendaDoctor->id,
        'consulting_room' => 'Consultorio 2',
        'slot_date' => $slotDate,
        'start_time' => '14:00',
        'end_time' => '14:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Booked,
    ]);

    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda mañana video',
        'health_center_id' => $healthCenter->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 1',
        'period_type' => SchedulePeriod::Weekly,
        'start_date' => $slotDate,
        'end_date' => now()->addWeeks(2)->toDateString(),
        'shift_preset' => ScheduleShiftPreset::Morning,
        'start_time' => '08:00',
        'end_time' => '12:00',
        'break_start_time' => null,
        'break_end_time' => null,
        'patients_per_hour' => 2,
        'visibility' => SlotVisibility::Public,
        'appointment_modality' => AppointmentModality::Video,
        'work_days' => [1, 3, 5],
        'is_active' => true,
    ]);
    AppointmentSlot::query()->create([
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $healthCenter->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $doctor->id,
        'consulting_room' => 'Consultorio 1',
        'slot_date' => $slotDate,
        'start_time' => '10:00',
        'end_time' => '10:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::Video,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    // Level 1: Centers (with search)
    $this->actingAs($admin)
        ->get('/dashboard/superusuario/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'centers')
            ->where('isPatientView', false)
            ->has('healthCenters', 2)
            ->where('items', null)
        );

    $this->actingAs($admin)
        ->get('/dashboard/superusuario/doctor-directory?search=Norte')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'centers')
            ->has('healthCenters', 1)
            ->where('healthCenters.0.id', $healthCenter->id)
            ->where('healthCenters.0.specialties_count', 2)
            ->where('healthCenters.0.has_available_agenda', true)
        );

    // Level 2: Branches (search must not 404 parent)
    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?health_center_id={$healthCenter->id}&search=NRT-01")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'branches')
            ->where('selectedHealthCenter.id', $healthCenter->id)
            ->has('branches', 1)
            ->where('branches.0.id', $branch->id)
            ->where('branches.0.specialties_count', 2)
            ->where('branches.0.has_available_agenda', true)
        );

    // Level 3: Specialties (search must not 404 parents)
    $branchQuery = "health_center_id={$healthCenter->id}&ambulatory_id={$branch->id}";
    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$branchQuery}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'specialties')
            ->where('selectedBranch.id', $branch->id)
            ->has('specialties', 2)
            ->where('specialties.0.name', 'Cardiología')
            ->where('specialties.0.doctors_count', 2)
            ->where('specialties.0.has_available_agenda', true)
            ->where('specialties.0.modalities', ['Presencial', 'Videollamada'])
            ->where('specialties.1.name', 'Pediatría')
            ->where('specialties.1.doctors_count', 0)
            ->where('specialties.1.has_available_agenda', false)
        );

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$branchQuery}&search=Cardio")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'specialties')
            ->has('specialties', 1)
            ->where('specialties.0.id', $cardiology->id)
        );

    // Level 4: Doctors in Cardiology
    $specQuery = "{$branchQuery}&medical_specialty_id={$cardiology->id}";
    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$specQuery}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('selectedSpecialty.id', $cardiology->id)
            ->where('items.per_page', 9)
            ->has('items.data', 2)
            ->where('items.data.0.id', $doctor->id)
            ->where('items.data.0.hasAgenda', true)
            ->where('items.data.0.gender', 'M')
            ->where('items.data.0.ratingAverage', 4.9)
            ->where('items.data.0.ratingCount', 42)
            ->where('items.data.0.primaryShiftLabel', 'Mañana (8:00 AM - 12:00 PM)')
            ->where('items.data.0.modalities.0.value', 'video')
            ->has('items.data.0.scheduleSummaries', 1)
            ->where('items.data.0.attentionDays', [1, 3, 5])
            ->where('items.data.1.id', $noAgendaDoctor->id)
            ->where('items.data.1.hasAgenda', false)
            ->where('items.data.1.gender', 'F')
        );

    // Filters: availability, shift, modality, min_rating, search
    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$specQuery}&availability=available")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
        );

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$specQuery}&availability=unavailable")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.id', $noAgendaDoctor->id)
        );

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$specQuery}&shift=afternoon")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.id', $noAgendaDoctor->id)
        );

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$specQuery}&modality=video")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
        );

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$specQuery}&min_rating=4.5")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
        );

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$specQuery}&search=Ruiz&per_page=12")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('items.per_page', 12)
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctor->id)
        );

    // Override respected: $doctor does not appear in Pediatrics at $branch
    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$branchQuery}&medical_specialty_id={$pediatrics->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->has('items.data', 0)
        );

    // Invalid hierarchy returns 404
    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?health_center_id={$healthCenter->id}&ambulatory_id={$otherBranch->id}")
        ->assertNotFound();

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?{$branchQuery}&medical_specialty_id={$otherSpecialty->id}")
        ->assertNotFound();

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?ambulatory_id={$branch->id}")
        ->assertNotFound();

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?medical_specialty_id={$cardiology->id}")
        ->assertNotFound();
});

it('auto-cascades single-option levels for patient role and preserves manual browsing for search and non-patients', function (): void {
    $patient = createDoctorDirectoryPatient();
    $admin = createDoctorDirectorySuperuser();

    $center = HealthCenter::factory()->create(['name' => 'Centro Único']);
    $branch = Ambulatory::factory()->create([
        'name' => 'Sucursal Principal',
        'health_center_id' => $center->id,
    ]);
    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $branch->medicalSpecialties()->sync([$cardiology->id]);

    $doctorUser = User::factory()->create(['name' => 'Elena Díaz']);
    UsersProfile::factory()->create([
        'user_id' => $doctorUser->id,
        'first_name' => 'Elena',
        'last_name' => 'Díaz',
        'gender' => Gender::Female->value,
    ]);
    $doctor = Doctor::factory()->create([
        'user_id' => $doctorUser->id,
        'is_active' => true,
    ]);
    $doctor->specialties()->sync([$cardiology->id]);
    $doctor->ambulatories()->sync([$branch->id]);

    // 1 center, 1 branch, 1 specialty, 1 doctor without available slots -> patient jumps straight to doctors with empty list
    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('isPatientView', true)
            ->where('selectedHealthCenter.id', $center->id)
            ->where('selectedBranch.id', $branch->id)
            ->where('selectedSpecialty.id', $cardiology->id)
            ->where('filters.health_center_id', $center->id)
            ->where('filters.ambulatory_id', $branch->id)
            ->where('filters.medical_specialty_id', $cardiology->id)
            ->where('filters.availability', 'all')
            ->where('autoSkippedLevels', [
                'centers' => true,
                'branches' => true,
                'specialties' => true,
            ])
            ->has('items.data', 0)
        );

    // Add a second doctor with an available public slot -> patient sees only that available doctor
    $availableDoctorUser = User::factory()->create(['name' => 'Marco Silva']);
    UsersProfile::factory()->create([
        'user_id' => $availableDoctorUser->id,
        'first_name' => 'Marco',
        'last_name' => 'Silva',
        'gender' => Gender::Male->value,
    ]);
    $availableDoctor = Doctor::factory()->create([
        'user_id' => $availableDoctorUser->id,
        'is_active' => true,
    ]);
    $availableDoctor->specialties()->sync([$cardiology->id]);
    $availableDoctor->ambulatories()->sync([$branch->id]);

    $slotDate = now()->addDays(2)->toDateString();
    $schedule = AppointmentSchedule::query()->create([
        'name' => 'Agenda disponible paciente',
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $availableDoctor->id,
        'consulting_room' => 'Consultorio 1',
        'period_type' => SchedulePeriod::Daily,
        'start_date' => $slotDate,
        'end_date' => now()->addWeeks(2)->toDateString(),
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
        'appointment_schedule_id' => $schedule->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $cardiology->id,
        'doctor_id' => $availableDoctor->id,
        'consulting_room' => 'Consultorio 1',
        'slot_date' => $slotDate,
        'start_time' => '09:00',
        'end_time' => '09:30',
        'slot_type' => SlotType::Attention,
        'appointment_modality' => AppointmentModality::InPerson,
        'visibility' => SlotVisibility::Public,
        'capacity' => 1,
        'status' => SlotStatus::Available,
    ]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctor-directory?availability=unavailable')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('isPatientView', true)
            ->where('filters.availability', 'all')
            ->has('items.data', 1)
            ->where('items.data.0.id', $availableDoctor->id)
        );

    // Superuser previewing patient route also gets auto-cascade and available-only doctors
    $this->actingAs($admin)
        ->get('/dashboard/paciente/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('isPatientView', true)
            ->where('autoSkippedLevels', [
                'centers' => true,
                'branches' => true,
                'specialties' => true,
            ])
            ->has('items.data', 1)
            ->where('items.data.0.id', $availableDoctor->id)
        );

    // Non-patient on superuser route with the exact same 1-1-1 structure stays on centers and sees both doctors inside
    $this->actingAs($admin)
        ->get('/dashboard/superusuario/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'centers')
            ->where('isPatientView', false)
            ->where('autoSkippedLevels', [
                'centers' => false,
                'branches' => false,
                'specialties' => false,
            ])
            ->where('items', null)
        );

    $this->actingAs($admin)
        ->get("/dashboard/superusuario/doctor-directory?health_center_id={$center->id}&ambulatory_id={$branch->id}&medical_specialty_id={$cardiology->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('isPatientView', false)
            ->has('items.data', 2)
        );

    // Adding a second specialty -> patient stops at specialties
    $pediatrics = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);
    $branch->medicalSpecialties()->sync([$cardiology->id, $pediatrics->id]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'specialties')
            ->where('autoSkippedLevels', [
                'centers' => true,
                'branches' => true,
                'specialties' => false,
            ])
            ->has('specialties', 2)
        );

    // Adding a second branch -> patient stops at branches
    $secondBranch = Ambulatory::factory()->create([
        'name' => 'Sucursal Este',
        'health_center_id' => $center->id,
    ]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'branches')
            ->where('autoSkippedLevels', [
                'centers' => true,
                'branches' => false,
                'specialties' => false,
            ])
            ->has('branches', 2)
        );

    // Searching inside branches when only 1 matches must NOT auto-jump to specialties
    $this->actingAs($patient)
        ->get("/dashboard/paciente/doctor-directory?health_center_id={$center->id}&search=Principal")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'branches')
            ->has('branches', 1)
            ->where('branches.0.id', $branch->id)
        );

    // Adding a second center -> patient stays on centers; choosing a 1-branch/1-specialty center jumps to doctors
    $secondCenter = HealthCenter::factory()->create(['name' => 'Centro Dos']);
    $singleBranch = Ambulatory::factory()->create([
        'name' => 'Sede Única Dos',
        'health_center_id' => $secondCenter->id,
    ]);
    $dermatology = MedicalSpecialty::factory()->create(['name' => 'Dermatología']);
    $singleBranch->medicalSpecialties()->sync([$dermatology->id]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'centers')
            ->where('autoSkippedLevels', [
                'centers' => false,
                'branches' => false,
                'specialties' => false,
            ])
            ->has('healthCenters', 2)
        );

    $this->actingAs($patient)
        ->get("/dashboard/paciente/doctor-directory?health_center_id={$secondCenter->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('directoryLevel', 'doctors')
            ->where('selectedHealthCenter.id', $secondCenter->id)
            ->where('selectedBranch.id', $singleBranch->id)
            ->where('selectedSpecialty.id', $dermatology->id)
            ->where('autoSkippedLevels', [
                'centers' => false,
                'branches' => true,
                'specialties' => true,
            ])
            ->has('items.data', 0)
        );
});
