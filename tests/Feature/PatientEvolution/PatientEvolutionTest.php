<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers patient-evolution as a consulta module and enforces role and permission access', function (): void {
    $this->get('/patient-evolution')->assertRedirect('/login');

    $module = Module::query()->where('name', 'patient-evolution')->firstOrFail();
    expect($module->display_name)->toBe('Evolución del Paciente')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'patient-evolution.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/patient-evolution')
        ->assertForbidden();

    // Superuser can open Evolución del Paciente
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/patient-evolution')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('patient_evolution/Index')
        );
});
