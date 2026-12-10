<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createModuleSuperuser(): User
{
    $superRole = Role::query()->firstOrCreate(
        ['slug' => Role::SUPERUSER_SLUG],
        ['name' => 'Superusuario']
    );

    $user = User::factory()->create(['active_role_id' => $superRole->id]);
    $user->roles()->sync([$superRole->id]);

    return $user;
}

it('defaults existing modules to CRUD and exposes all 6 module types on index', function (): void {
    $admin = createModuleSuperuser();

    $module = Module::query()->create([
        'name' => 'patients',
        'display_name' => 'Pacientes',
        'description' => 'Gestión de pacientes',
    ]);

    expect($module->fresh()->type)->toBe(ModuleType::Crud);

    $this->actingAs($admin)
        ->get('/modules')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('modules/Index')
            ->has('availableTypes', 6)
            ->where('availableTypes.0.label', 'CRUD')
            ->where('availableTypes.1.label', 'Consulta')
            ->where('availableTypes.2.label', 'Registro')
            ->where('availableTypes.3.label', 'Actualización')
            ->where('availableTypes.4.label', 'Búsqueda')
            ->where('availableTypes.5.label', 'Directorio')
        );
});

it('updates module type for existing modules and filters by type', function (): void {
    $admin = createModuleSuperuser();

    $auditModule = Module::query()->firstOrCreate(
        ['name' => 'audit-logs'],
        ['display_name' => 'Auditoría', 'description' => 'Trazabilidad']
    );

    $directoryModule = Module::query()->create([
        'name' => 'clinical-directory',
        'display_name' => 'Directorio Clínico',
        'type' => ModuleType::Directory->value,
        'description' => 'Directorio de especialistas',
    ]);

    // Update kebab-case module to Consulta
    $this->actingAs($admin)
        ->patch("/modules/{$auditModule->id}", [
            'name' => 'audit-logs',
            'display_name' => 'Auditoría',
            'type' => ModuleType::Query->value,
            'description' => 'Consulta de trazabilidad',
        ])
        ->assertRedirect('/modules');

    expect($auditModule->fresh()->type)->toBe(ModuleType::Query);

    // Rejects invalid module type
    $this->actingAs($admin)
        ->patch("/modules/{$auditModule->id}", [
            'name' => 'audit-logs',
            'type' => 'invalido',
        ])
        ->assertSessionHasErrors('type');

    // Filter by type=consulta finds audit-logs only
    $this->actingAs($admin)
        ->get('/modules?type=consulta')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('modules/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $auditModule->id)
            ->where('items.data.0.type', 'consulta')
            ->where('items.data.0.typeLabel', 'Consulta')
        );

    // Filter by type=directorio finds clinical-directory only
    $this->actingAs($admin)
        ->get('/modules?type=directorio')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('modules/Index')
            ->has('items.data', 1)
            ->where('items.data.0.id', $directoryModule->id)
            ->where('items.data.0.type', 'directorio')
            ->where('items.data.0.typeLabel', 'Directorio')
        );
});
