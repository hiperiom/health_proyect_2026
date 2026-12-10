<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers doctor-dashboard as a consulta module and enforces role and permission access', function (): void {
    $this->get('/doctor-dashboard')->assertRedirect('/login');

    $module = Module::query()->where('name', 'doctor-dashboard')->firstOrFail();
    expect($module->display_name)->toBe('Dashboard Doctores')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'doctor-dashboard.read')->exists())->toBeTrue();

    // Patient role is forbidden
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/doctor-dashboard')
        ->assertForbidden();

    // Doctor role can access Dashboard Doctores
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();
    $doctor = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctor->roles()->sync([$doctorRole->id]);

    $this->actingAs($doctor)
        ->get('/doctor-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor_dashboard/Index')
        );

    // Superuser can also open Dashboard Doctores
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/doctor-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('doctor_dashboard/Index')
        );
});
