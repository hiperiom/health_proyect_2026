<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers nurse-dashboard as a consulta module and enforces role and permission access', function (): void {
    $this->get('/nurse-dashboard')->assertRedirect('/login');

    $module = Module::query()->where('name', 'nurse-dashboard')->firstOrFail();
    expect($module->display_name)->toBe('Dashboard Enfermería')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'nurse-dashboard.read')->exists())->toBeTrue();

    // Patient role is forbidden
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/nurse-dashboard')
        ->assertForbidden();

    // Nursing role can access Dashboard Enfermería
    $nurseRole = Role::query()->where('slug', 'enfermeria')->firstOrFail();
    $nurse = User::factory()->create(['active_role_id' => $nurseRole->id]);
    $nurse->roles()->sync([$nurseRole->id]);

    $this->actingAs($nurse)
        ->get('/nurse-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nurse_dashboard/Index')
        );

    // Superuser can also open Dashboard Enfermería
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/nurse-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('nurse_dashboard/Index')
        );
});
