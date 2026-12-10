<?php

use App\Enums\ModuleType;
use App\Models\Doctor;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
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
        ['display_name' => 'Directorio Médico', 'type' => ModuleType::Directory->value]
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

it('allows a patient role with doctor-directory.read to browse the directory while remaining forbidden from admin doctors CRUD', function (): void {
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

    $this->actingAs($patient)
        ->get('/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor_directory/Index')
        );

    $this->actingAs($patient)
        ->get('/doctors')
        ->assertForbidden();

    $this->actingAs($patient)
        ->post('/doctor-directory', [])
        ->assertStatus(405);
});

it('lists doctors in directory format and filters by search, specialty, availability, and state', function (): void {
    $admin = createDoctorDirectorySuperuser();

    $cardiology = MedicalSpecialty::factory()->create(['name' => 'Cardiología']);
    $pediatrics = MedicalSpecialty::factory()->create(['name' => 'Pediatría']);
    $miranda = State::factory()->create(['name' => 'Miranda', 'is_active' => true]);
    $carabobo = State::factory()->create(['name' => 'Carabobo', 'is_active' => true]);

    $userAvailable = User::factory()->create(['name' => 'Carlos Mendoza']);
    UsersProfile::factory()->create([
        'user_id' => $userAvailable->id,
        'first_name' => 'Carlos',
        'last_name' => 'Mendoza',
        'state_id' => $miranda->id,
    ]);
    $doctorAvailable = Doctor::factory()->create([
        'user_id' => $userAvailable->id,
        'license_number' => 'MPPS-111222',
        'is_active' => true,
    ]);
    $doctorAvailable->specialties()->sync([$cardiology->id]);

    $userUnavailable = User::factory()->create(['name' => 'Elena Silva']);
    UsersProfile::factory()->create([
        'user_id' => $userUnavailable->id,
        'first_name' => 'Elena',
        'last_name' => 'Silva',
        'state_id' => $carabobo->id,
    ]);
    $doctorUnavailable = Doctor::factory()->create([
        'user_id' => $userUnavailable->id,
        'license_number' => 'MPPS-333444',
        'is_active' => false,
    ]);
    $doctorUnavailable->specialties()->sync([$pediatrics->id]);

    // Default pagination is 9 (multiples of 3) and active doctors appear first
    $this->actingAs($admin)
        ->get('/doctor-directory')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor_directory/Index')
            ->where('items.per_page', 9)
            ->has('items.data', 2)
            ->where('items.data.0.id', $doctorAvailable->id)
            ->where('items.data.1.id', $doctorUnavailable->id)
            ->has('availableSpecialties')
            ->has('availableStates')
        );

    // Filter by specialty + availability + state + search
    $this->actingAs($admin)
        ->get("/doctor-directory?specialty_id={$cardiology->id}&availability=available&state_id={$miranda->id}&search=Mendoza")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor_directory/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctorAvailable->id)
        );

    // Filter by unavailable
    $this->actingAs($admin)
        ->get('/doctor-directory?availability=unavailable&per_page=12')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor_directory/Index')
            ->where('items.per_page', 12)
            ->has('items.data', 1)
            ->where('items.data.0.id', $doctorUnavailable->id)
        );
});
