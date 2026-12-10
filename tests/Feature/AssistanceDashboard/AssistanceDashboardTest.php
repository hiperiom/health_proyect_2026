<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('registers assistance-dashboard as a consulta module and enforces role and permission access', function (): void {
    $this->get('/assistance-dashboard')->assertRedirect('/login');

    $module = Module::query()->where('name', 'assistance-dashboard')->firstOrFail();
    expect($module->display_name)->toBe('Dashboard Personal Asistencial')
        ->and($module->type)->toBe(ModuleType::Query);

    expect(Permission::query()->where('slug', 'assistance-dashboard.read')->exists())->toBeTrue();

    // Patient role is forbidden
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)
        ->get('/assistance-dashboard')
        ->assertForbidden();

    // Assistance staff role can access Dashboard Personal Asistencial
    $assistanceRole = Role::query()->where('slug', 'asistencial')->firstOrFail();
    $assistant = User::factory()->create(['active_role_id' => $assistanceRole->id]);
    $assistant->roles()->sync([$assistanceRole->id]);

    $this->actingAs($assistant)
        ->get('/assistance-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('assistance_dashboard/Index')
        );

    // Superuser can also open Dashboard Personal Asistencial
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/assistance-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('assistance_dashboard/Index')
        );
});
