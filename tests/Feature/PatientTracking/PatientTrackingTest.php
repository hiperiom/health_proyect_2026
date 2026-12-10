<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers patient-tracking as a consulta module and enforces role and permission access', function (): void {
    $this->get('/patient-tracking')->assertRedirect('/login');

    $module = Module::query()->where('name', 'patient-tracking')->firstOrFail();
    expect($module->display_name)->toBe('Seguimiento de Pacientes')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'patient-tracking.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/patient-tracking')
        ->assertForbidden();

    // Superuser can open Seguimiento de Pacientes
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/patient-tracking')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_tracking/Index')
        );
});
