<?php

use App\Enums\ModuleType;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use App\Services\AdminDashboard\AdminDashboardQueryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;

function createAdminDashboardUser(string $roleSlug): User
{
    $role = Role::query()->where('slug', $roleSlug)->firstOrFail();

    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $role->id,
    ]);

    $user->roles()->sync([$role->id]);

    return $user->fresh();
}

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    // Ensure admin-dashboard module & permission are attached to administrador & superusuario
    $module = Module::query()->where('name', 'admin-dashboard')->firstOrFail();
    $permissionId = DB::table('permissions')->where('slug', 'admin-dashboard.read')->value('id');

    foreach ([Role::SUPERUSER_SLUG, 'administrador'] as $slug) {
        $roleId = Role::query()->where('slug', $slug)->value('id');

        if ($roleId && ! DB::table('roles_modules')->where('role_id', $roleId)->where('module_id', $module->id)->exists()) {
            DB::table('roles_modules')->insert([
                'role_id' => $roleId,
                'module_id' => $module->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if ($roleId && $permissionId && ! DB::table('roles_modules_permissions')
            ->where('role_id', $roleId)
            ->where('module_id', $module->id)
            ->where('permission_id', $permissionId)
            ->exists()) {
            DB::table('roles_modules_permissions')->insert([
                'role_id' => $roleId,
                'module_id' => $module->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
});

it('registers admin-dashboard as consulta and enforces role-based access', function () {
    $module = Module::query()->where('name', 'admin-dashboard')->first();

    expect($module)->not->toBeNull()
        ->and($module->type)->toBe(ModuleType::Query)
        ->and($module->display_name)->toBe('Dashboard Administrador');

    // Guest redirected to login
    $this->get('/admin-dashboard')->assertRedirect('/login');

    // Non-admin roles denied (403)
    foreach (['paciente', 'doctor', 'enfermeria'] as $deniedRole) {
        $user = createAdminDashboardUser($deniedRole);
        $this->actingAs($user)
            ->get('/admin-dashboard')
            ->assertForbidden();
    }

    // Non-superuser Administrator granted (200)
    $admin = createAdminDashboardUser('administrador');
    $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->component('admin_dashboard/Index')
            ->where('scopeNotice.is_superuser', false)
            ->has('kpis')
            ->has('infrastructure')
            ->has('workforce')
            ->has('clinicalOps')
            ->has('alerts')
        );
});

it('strictly excludes superuser accounts and superuser governance modules from the admin dashboard', function () {
    $admin = createAdminDashboardUser('administrador');

    // Give admin access to both operational and (even if misconfigured) superuser-only modules to verify hard filtering.
    $adminRoleId = Role::query()->where('slug', 'administrador')->value('id');
    foreach (['health-centers', 'ambulatories', 'roles', 'permissions', 'modules', 'audit-logs'] as $modName) {
        $modId = Module::query()->where('name', $modName)->value('id');
        if ($modId && ! DB::table('roles_modules')->where('role_id', $adminRoleId)->where('module_id', $modId)->exists()) {
            DB::table('roles_modules')->insert([
                'role_id' => $adminRoleId,
                'module_id' => $modId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    $superuserIds = User::query()
        ->whereHas('roles', fn ($q) => $q->where('slug', Role::SUPERUSER_SLUG))
        ->pluck('id')
        ->all();

    $nonSuperuserCount = User::query()
        ->whereDoesntHave('roles', fn ($q) => $q->where('slug', Role::SUPERUSER_SLUG))
        ->count();

    $response = $this->actingAs($admin)
        ->get('/admin-dashboard')
        ->assertSuccessful();

    $props = $response->original->getData()['page']['props'];

    expect($props['kpis']['operational_users_total'])->toBe($nonSuperuserCount);

    $recentIds = collect($props['recentOperationalUsers'])->pluck('id')->all();
    foreach ($superuserIds as $suId) {
        expect($recentIds)->not->toContain($suId);
    }

    $shortcutSlugs = collect($props['shortcuts'])->pluck('slug')->all();
    foreach (AdminDashboardQueryService::SUPERUSER_ONLY_MODULES as $forbiddenSlug) {
        expect($shortcutSlugs)->not->toContain($forbiddenSlug);
    }
    expect($shortcutSlugs)->toContain('health-centers')
        ->and($shortcutSlugs)->not->toContain('ambulatories')
        ->and($shortcutSlugs)->not->toContain('consulting-rooms');
});

it('filters branches by health center and supports range queries', function () {
    $admin = createAdminDashboardUser('administrador');

    $centerA = HealthCenter::factory()->create(['name' => 'Hospital Central Norte', 'is_active' => true]);
    $centerB = HealthCenter::factory()->create(['name' => 'Clínica Sur', 'is_active' => true]);

    Ambulatory::factory()->create(['name' => 'Sede Norte 1', 'health_center_id' => $centerA->id, 'is_active' => true]);
    Ambulatory::factory()->create(['name' => 'Sede Sur 1', 'health_center_id' => $centerB->id, 'is_active' => true]);

    $this->actingAs($admin)
        ->get('/admin-dashboard?health_center_id='.$centerA->id.'&range=30d')
        ->assertSuccessful()
        ->assertInertia(fn ($page) => $page
            ->where('filters.health_center_id', $centerA->id)
            ->where('filters.range', '30d')
            ->has('branches', 1)
            ->where('branches.0.name', 'Sede Norte 1')
        );
});
