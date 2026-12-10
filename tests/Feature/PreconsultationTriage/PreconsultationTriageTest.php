<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers preconsultation-triage as a registro module and enforces role and permission access', function (): void {
    $this->get('/preconsultation-triage')->assertRedirect('/login');

    $module = Module::query()->where('name', 'preconsultation-triage')->firstOrFail();
    expect($module->display_name)->toBe('Triaje Preconsulta')
        ->and($module->type)->toBe(ModuleType::Registration);

    expect(Permission::query()->where('slug', 'preconsultation-triage.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/preconsultation-triage')
        ->assertForbidden();

    // Superuser can open Triaje Preconsulta
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/preconsultation-triage')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('preconsultation_triage/Index')
        );
});
