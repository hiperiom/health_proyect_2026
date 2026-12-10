<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers patient-dashboard as a consulta module and enforces role and permission access', function (): void {
    $this->get('/patient-dashboard')->assertRedirect('/login');

    $module = Module::query()->where('name', 'patient-dashboard')->firstOrFail();
    expect($module->display_name)->toBe('Dashboard Pacientes')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'patient-dashboard.read')->exists())->toBeTrue();

    // Role without permission is forbidden
    $restrictedRole = Role::query()->firstOrCreate(['slug' => 'sin-acceso-panel'], ['name' => 'Sin Acceso']);
    $restrictedUser = User::factory()->create(['active_role_id' => $restrictedRole->id]);
    $restrictedUser->roles()->sync([$restrictedRole->id]);

    $this->actingAs($restrictedUser)
        ->get('/patient-dashboard')
        ->assertForbidden();

    // Patient role can access Dashboard Pacientes
    $patientRole = Role::query()->where('slug', 'paciente')->firstOrFail();
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
        );

    // Superuser can also open Dashboard Pacientes
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_dashboard/Index')
        );
});
