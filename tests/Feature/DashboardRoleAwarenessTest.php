<?php

use App\Models\AuditLog;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Inertia\Testing\AssertableInertia as Assert;

it('renders admin dashboard mode for superuser and administrator', function (): void {
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    AuditLog::query()->create([
        'user_id' => $user->id,
        'action' => 'INSERT',
        'target_resource' => 'users.store',
        'target_id' => $user->id,
        'payload' => ['method' => 'POST'],
        'ip_address' => '127.0.0.1',
        'performed_at' => now(),
    ]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('dashboardMode', 'admin')
            ->has('metrics.totalUsers')
            ->where('metrics.totalAuditLogs', 1)
            ->has('recentUsers')
            ->has('recentAuditLogs', 1)
        );
});

it('renders clinical dashboard mode for clinical staff roles', function (): void {
    $doctorRole = Role::query()->firstOrCreate(
        ['slug' => 'doctor'],
        ['name' => 'Doctor']
    );
    $doctorModule = Module::query()->firstOrCreate(
        ['name' => 'doctor-dashboard'],
        ['display_name' => 'Dashboard Doctores']
    );
    $doctorRole->modules()->syncWithoutDetaching([$doctorModule->id]);
    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($doctor)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('dashboardMode', 'clinical')
            ->where('clinicalMetrics.totalPatients', 1)
            ->has('recentPatients', 1)
            ->missing('recentUsers')
        );
});

it('redirects patients from the generic dashboard to the patient dashboard module', function (): void {
    $patientRole = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    UsersProfile::factory()->create([
        'user_id' => $patient->id,
        'first_name' => 'Ana',
        'last_name' => 'Pérez',
        'dni' => '12345678',
    ]);

    User::factory()->count(3)->create();

    // The generic dashboard is never rendered for patients: the patient
    // dashboard module is their only home, so no other users' data can
    // leak through this route.
    $this->actingAs($patient)
        ->get('/dashboard')
        ->assertRedirect(route('patient-dashboard.index'));
});

it('redirects users without a dashboard module to their first accessible module', function (): void {
    $usersModule = Module::query()->firstOrCreate(
        ['name' => 'users'],
        ['display_name' => 'Usuarios']
    );
    $role = Role::query()->firstOrCreate(
        ['slug' => 'recepcionista'],
        ['name' => 'Recepcionista']
    );
    $role->modules()->sync([$usersModule->id]);

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertRedirect('/users');
});

it('forbids the dashboard when the active role has no accessible modules', function (): void {
    $role = Role::query()->firstOrCreate(
        ['slug' => 'sin-modulos'],
        ['name' => 'Sin Módulos']
    );

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    $this->actingAs($user)
        ->get('/dashboard')
        ->assertForbidden();
});

it('limits the patient role default modules to doctor-directory, new-appointment, and patient-dashboard', function (): void {
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $moduleNames = $patientRole->modules()->orderBy('name')->pluck('name')->all();
    $permissionSlugs = $patientRole->modulePermissions()->orderBy('slug')->pluck('slug')->all();

    expect($moduleNames)->toBe(['doctor-directory', 'new-appointment', 'patient-dashboard'])
        ->and($permissionSlugs)->toBe([
            'doctor-directory.read',
            'new-appointment.create',
            'new-appointment.read',
            'patient-dashboard.read',
        ]);

    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.hasFacilities', false)
            ->where('auth.accessibleModules', fn ($mods): bool => collect($mods)->sort()->values()->all() === ['doctor-directory', 'new-appointment', 'patient-dashboard'])
        );

    $this->get('/doctor-directory')->assertOk();
    $this->get('/new-appointment')->assertOk();
    $this->get('/home-care')->assertForbidden();
});
