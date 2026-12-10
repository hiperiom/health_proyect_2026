<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers home-care as a consulta module and enforces role and permission access', function (): void {
    $this->get('/home-care')->assertRedirect('/login');

    $module = Module::query()->where('name', 'home-care')->firstOrFail();
    expect($module->display_name)->toBe('Atención Domiciliaria')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'home-care.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/home-care')
        ->assertForbidden();

    // Superuser can open Atención Domiciliaria
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/home-care')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('home_care/Index')
        );
});
