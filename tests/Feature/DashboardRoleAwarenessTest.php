<?php

use App\Models\AuditLog;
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

it('renders patient dashboard mode without leaking other users data', function (): void {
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

    $this->actingAs($patient)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('dashboardMode', 'patient')
            ->where('patientSummary.profile.fullName', 'Ana Pérez')
            ->missing('recentUsers')
            ->missing('recentPatients')
        );
});
