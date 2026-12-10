<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers waiting-room as a consulta module and enforces role and permission access', function (): void {
    $this->get('/waiting-room')->assertRedirect('/login');

    $module = Module::query()->where('name', 'waiting-room')->firstOrFail();
    expect($module->display_name)->toBe('Sala de Espera')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'waiting-room.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/waiting-room')
        ->assertForbidden();

    // Superuser can open Sala de Espera
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/waiting-room')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('waiting_room/Index')
        );
});
