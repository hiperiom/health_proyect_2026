<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers digital-queue as a consulta module and enforces role and permission access', function (): void {
    $this->get('/digital-queue')->assertRedirect('/login');

    $module = Module::query()->where('name', 'digital-queue')->firstOrFail();
    expect($module->display_name)->toBe('Turnero Digital')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'digital-queue.read')->exists())->toBeTrue();

    // Patient role has no access
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/digital-queue')
        ->assertForbidden();

    // Superuser can open Turnero Digital
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/digital-queue')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('digital_queue/Index')
        );
});
