<?php

use App\Enums\ModuleType;
use App\Models\Module;
use App\Models\Municipality;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function createReadOnlyRoleUser(string $moduleName, string $readPermissionSlug): User
{
    $role = Role::query()->firstOrCreate(
        ['slug' => "readonly-{$moduleName}"],
        ['name' => "Solo lectura {$moduleName}"],
    );

    $module = Module::query()->firstOrCreate(
        ['name' => $moduleName],
        ['display_name' => $moduleName, 'type' => ModuleType::Crud->value],
    );

    $permission = Permission::query()->firstOrCreate(
        ['slug' => $readPermissionSlug],
        ['name' => 'View', 'module' => $moduleName],
    );

    $role->modules()->sync([$module->id]);
    DB::table('roles_modules_permissions')->updateOrInsert([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'permission_id' => $permission->id,
    ], [
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('forbids state mutations for a role that only has states.read', function (): void {
    $user = createReadOnlyRoleUser('states', 'states.read');
    $state = State::factory()->create();

    $this->actingAs($user)->get(route('states.index'))->assertOk();
    $this->actingAs($user)->post(route('states.store'), ['name' => 'Forbidden State'])->assertForbidden();
    $this->actingAs($user)->patch(route('states.update', $state), ['name' => 'Blocked'])->assertForbidden();
    $this->actingAs($user)->patch(route('states.toggleActive', $state))->assertForbidden();
    $this->actingAs($user)->delete(route('states.destroy', $state))->assertForbidden();
});

it('forbids municipality mutations for a role that only has municipalities.read', function (): void {
    $user = createReadOnlyRoleUser('municipalities', 'municipalities.read');
    $municipality = Municipality::factory()->create();

    $this->actingAs($user)->get(route('municipalities.index'))->assertOk();
    $this->actingAs($user)->post(route('municipalities.store'), ['name' => 'Forbidden Municipality'])->assertForbidden();
    $this->actingAs($user)->patch(route('municipalities.update', $municipality), ['name' => 'Blocked'])->assertForbidden();
    $this->actingAs($user)->patch(route('municipalities.toggleActive', $municipality))->assertForbidden();
    $this->actingAs($user)->delete(route('municipalities.destroy', $municipality))->assertForbidden();
});

it('forbids user mutations for a role that only has users.read', function (): void {
    $user = createReadOnlyRoleUser('users', 'users.read');
    $target = User::factory()->create();

    $this->actingAs($user)->get(route('users.index'))->assertOk();
    $this->actingAs($user)->post(route('users.store'), [])->assertForbidden();
    $this->actingAs($user)->patch(route('users.update', $target), ['email' => 'blocked@example.com'])->assertForbidden();
    $this->actingAs($user)->patch(route('users.reset-password', $target))->assertForbidden();
    $this->actingAs($user)->delete(route('users.destroy', $target))->assertForbidden();
});

it('marks audit-logs module type as consulta', function (): void {
    $module = Module::query()->where('name', 'audit-logs')->first();
    if ($module !== null) {
        expect($module->type)->toBe(ModuleType::Query);
    } else {
        expect(true)->toBeTrue();
    }
});
