<?php

declare(strict_types=1);

use App\Enums\AppointmentBookingStatus;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function makeRoleActor(string $roleSlug, string $roleName, array $modules = []): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => $roleSlug],
        ['name' => $roleName],
    );

    if ($modules !== []) {
        $moduleIds = collect($modules)->map(function (string $moduleName) use ($role): int {
            $module = Module::query()->firstOrCreate(
                ['name' => $moduleName],
                ['display_name' => ucfirst(str_replace('-', ' ', $moduleName))],
            );

            $permission = Permission::query()->firstOrCreate(
                ['slug' => "{$moduleName}.read"],
                ['name' => 'View', 'module' => $moduleName],
            );

            DB::table('roles_modules_permissions')->insertOrIgnore([
                'role_id' => $role->id,
                'module_id' => $module->id,
                'permission_id' => $permission->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $module->id;
        })->all();

        $role->modules()->syncWithoutDetaching($moduleIds);
    }

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('renders dedicated independent dashboard pages under /dashboard/{role} for every built-in role', function (): void {
    $super = makeRoleActor(Role::SUPERUSER_SLUG, 'Superusuario');
    $this->actingAs($super)
        ->get('/dashboard/superusuario')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('superusuario/Dashboard')
            ->where('auth.routeRoleSlug', 'superusuario')
            ->where('auth.isPreviewingRoleRoute', false)
        );

    $admin = makeRoleActor('administrador', 'Administrador', ['admin-dashboard', 'users']);
    $this->actingAs($admin)
        ->get('/dashboard/administrador')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('administrador/Dashboard')
            ->where('auth.routeRoleSlug', 'administrador')
        );

    $doctor = makeRoleActor('doctor', 'Doctor', ['doctor-dashboard']);
    $this->actingAs($doctor)
        ->get('/dashboard/doctor')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor/Dashboard')
            ->where('auth.routeRoleSlug', 'doctor')
        );

    $nurse = makeRoleActor('enfermeria', 'Enfermería', ['nurse-dashboard']);
    $this->actingAs($nurse)
        ->get('/dashboard/enfermeria')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('enfermeria/Dashboard')
            ->where('auth.routeRoleSlug', 'enfermeria')
        );

    $assistant = makeRoleActor('asistencial', 'Personal Asistencial', ['assistance-dashboard']);
    $this->actingAs($assistant)
        ->get('/dashboard/asistencial')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('asistencial/Dashboard')
            ->where('auth.routeRoleSlug', 'asistencial')
        );

    $patient = makeRoleActor('paciente', 'Paciente', ['patient-dashboard']);
    $this->actingAs($patient)
        ->get('/dashboard/paciente')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('paciente/Dashboard')
            ->where('auth.routeRoleSlug', 'paciente')
        );
});

it('supports custom roles created in /roles under /dashboard/{slug} governed by roles_modules', function (): void {
    $pharmacist = makeRoleActor('farmaceutico', 'Farmacéutico', ['doctor-directory']);

    $this->actingAs($pharmacist)
        ->get('/dashboard/farmaceutico')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboards/RoleDashboard')
            ->where('role.slug', 'farmaceutico')
            ->where('stats.assignedModulesCount', 1)
        );

    $this->get('/dashboard/farmaceutico/doctor-directory')->assertOk();
    $this->get('/dashboard/farmaceutico/users')->assertForbidden();
    $this->get('/dashboard/superusuario/roles')->assertForbidden();
});

it('strictly forbids cross-role URL manipulation while allowing superusuario preview', function (): void {
    $assistant = makeRoleActor('asistencial', 'Personal Asistencial', ['assistance-dashboard']);
    makeRoleActor('administrador', 'Administrador', ['admin-dashboard', 'users']);

    $this->actingAs($assistant)
        ->get('/dashboard/administrador')
        ->assertForbidden();

    $this->get('/dashboard/administrador/users')->assertForbidden();
    $this->get('/dashboard/superusuario/roles')->assertForbidden();
    $this->get('/dashboard/no-existe')->assertNotFound();

    $super = makeRoleActor(Role::SUPERUSER_SLUG, 'Superusuario');
    $this->actingAs($super)
        ->get('/dashboard/asistencial')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('asistencial/Dashboard')
            ->where('auth.routeRoleSlug', 'asistencial')
            ->where('auth.isPreviewingRoleRoute', true)
        );

    $this->get('/dashboard/asistencial/assistance-dashboard')->assertOk();
});

it('redirects legacy flat routes with 302 preserving subpath and query string', function (): void {
    $super = makeRoleActor(Role::SUPERUSER_SLUG, 'Superusuario');
    $this->actingAs($super)
        ->get('/dashboard')
        ->assertRedirect('/dashboard/superusuario');

    $this->get('/users')
        ->assertRedirect('/dashboard/superusuario/users');

    $assistant = makeRoleActor('asistencial', 'Personal Asistencial', ['assistance-dashboard']);
    $this->actingAs($assistant)
        ->get('/assistance-dashboard?stage=to_check')
        ->assertRedirect('/dashboard/asistencial/assistance-dashboard?stage=to_check');

    $patient = makeRoleActor('paciente', 'Paciente', ['patient-dashboard']);
    $this->actingAs($patient)
        ->get('/dashboard')
        ->assertRedirect('/dashboard/paciente');

    $this->get('/patient-dashboard/documents')
        ->assertRedirect('/dashboard/paciente/patient-dashboard/documents');
});

it('preserves route parameter binding after forgetting role parameter', function (): void {
    $super = makeRoleActor(Role::SUPERUSER_SLUG, 'Superusuario');
    $targetRole = Role::query()->firstOrCreate(
        ['slug' => 'auditor-interno'],
        ['name' => 'Auditor Interno'],
    );
    $targetUser = User::factory()->create(['name' => 'Nombre Original']);
    UsersProfile::factory()->create([
        'user_id' => $targetUser->id,
        'first_name' => 'Nombre',
        'last_name' => 'Original',
    ]);

    $this->actingAs($super)
        ->get("/dashboard/superusuario/roles/{$targetRole->id}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Index')
            ->where('item.id', $targetRole->id)
        );

    $this->patch("/dashboard/superusuario/users/{$targetUser->id}", [
        'first_name' => 'Nombre',
        'last_name' => 'Actualizado',
        'email' => $targetUser->email,
        'status' => 'active',
    ])->assertRedirect('/dashboard/superusuario/users');

    expect($targetUser->refresh()->name)->toBe('Nombre Actualizado');

    $center = HealthCenter::factory()->create(['is_active' => true]);
    $branch = Ambulatory::factory()->create(['health_center_id' => $center->id, 'is_active' => true]);
    $specialty = MedicalSpecialty::factory()->create(['is_active' => true]);
    $doctorUser = User::factory()->create();
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);
    $patient = User::factory()->create();

    $booking = AppointmentBooking::factory()->pendingConfirmation()->create([
        'patient_user_id' => $patient->id,
        'health_center_id' => $center->id,
        'ambulatory_id' => $branch->id,
        'medical_specialty_id' => $specialty->id,
        'doctor_id' => $doctor->id,
        'appointment_date' => now()->toDateString(),
        'appointment_time' => '09:00',
    ]);

    $this->post("/dashboard/superusuario/assistance-dashboard/bookings/{$booking->id}/confirm")
        ->assertRedirect();

    expect($booking->refresh()->status)->toBe(AppointmentBookingStatus::Confirmed->value);
});
