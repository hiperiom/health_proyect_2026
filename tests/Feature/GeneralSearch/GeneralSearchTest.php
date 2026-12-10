<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers general-search as a busqueda module and enforces role and permission access', function (): void {
    $this->get('/general-search')->assertRedirect('/login');

    $module = Module::query()->where('name', 'general-search')->firstOrFail();
    expect($module->display_name)->toBe('Buscador General')
        ->and($module->type)->toBe(ModuleType::Search);

    expect(Permission::query()->where('slug', 'general-search.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/general-search')
        ->assertForbidden();

    // Superuser can open Buscador General
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/general-search')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('general_search/Index')
        );
});
