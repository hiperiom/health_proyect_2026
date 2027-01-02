<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers medical-consultation as a registro module and enforces role and permission access', function (): void {
    $this->get('/medical-consultation')->assertRedirect('/login');

    $module = Module::query()->where('name', 'medical-consultation')->firstOrFail();
    expect($module->display_name)->toBe('Consulta Médica')
        ->and($module->type)->toBe(ModuleType::Registration);

    expect(Permission::query()->where('slug', 'medical-consultation.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id, 'requires_profile_completion' => false]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/dashboard/paciente/medical-consultation')
        ->assertForbidden();

    // Superuser can open Consulta Médica
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario/medical-consultation')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('medical_consultation/Index')
        );
});
