<?php

use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\Doctor;
use App\Models\HealthCenter;
use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function grantModulePermission(Role $role, string $moduleName, string $permissionSlug): void
{
    $module = Module::query()->where('name', $moduleName)->firstOrFail();
    $permission = Permission::query()->where('slug', $permissionSlug)->firstOrFail();

    DB::table('roles_modules')->updateOrInsert([
        'role_id' => $role->id,
        'module_id' => $module->id,
    ], ['created_at' => now(), 'updated_at' => now()]);

    DB::table('roles_modules_permissions')->updateOrInsert([
        'role_id' => $role->id,
        'module_id' => $module->id,
        'permission_id' => $permission->id,
    ], ['created_at' => now(), 'updated_at' => now()]);
}

it('enforces read-only, admin, patient, and anti-IDOR scopeBindings rules on consolidated infrastructure', function (): void {
    $centerA = HealthCenter::factory()->create(['name' => 'Centro A Test']);
    $centerB = HealthCenter::factory()->create(['name' => 'Centro B Test']);
    $branchA = Ambulatory::factory()->create(['health_center_id' => $centerA->id]);
    $branchB = Ambulatory::factory()->create(['health_center_id' => $centerB->id]);
    $floorA = BranchFloor::factory()->groundFloor()->create(['ambulatory_id' => $branchA->id]);

    // Read-only role can GET /health-centers but gets 403 on mutations
    $readerRole = Role::query()->firstOrCreate(['slug' => 'infra-reader'], ['name' => 'Lector Infra']);
    grantModulePermission($readerRole, 'health-centers', 'health-centers.read');
    $reader = User::factory()->create(['active_role_id' => $readerRole->id]);
    $reader->roles()->sync([$readerRole->id]);

    $this->actingAs($reader)->get('/health-centers')->assertOk();
    $this->actingAs($reader)->post("/health-centers/{$centerA->id}/branches", ['name' => 'No permitido'])->assertForbidden();
    $this->actingAs($reader)->patch("/health-centers/{$centerA->id}/toggle-active")->assertForbidden();

    // Patient gets 403
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);
    $this->actingAs($patient)->get('/health-centers')->assertForbidden();

    // Anti-IDOR via scopeBindings: branchB does NOT belong to centerA -> 404
    $superRole = Role::query()->firstOrCreate(['slug' => Role::SUPERUSER_SLUG], ['name' => 'Superusuario']);
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->patch("/health-centers/{$centerA->id}/branches/{$branchB->id}/toggle-active")
        ->assertNotFound();

    // Doctor with read permission only sees assigned centers/branches
    $doctorRole = Role::query()->firstOrCreate(['slug' => 'doctor'], ['name' => 'Doctor']);
    grantModulePermission($doctorRole, 'health-centers', 'health-centers.read');
    $doctorUser = User::factory()->create(['active_role_id' => $doctorRole->id]);
    $doctorUser->roles()->sync([$doctorRole->id]);
    $doctor = Doctor::factory()->create(['user_id' => $doctorUser->id, 'is_active' => true]);
    $doctor->healthCenters()->sync([$centerA->id]);
    $doctor->ambulatories()->sync([$branchA->id]);

    $this->actingAs($doctorUser)
        ->get('/health-centers')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('health_centers/Index')
            ->where('workspace.centers', fn ($centers): bool => collect($centers)->pluck('id')->all() === [$centerA->id])
        );
});

it('redirects deprecated standalone routes to /health-centers with permission checks and excludes them from sidebar modules', function (): void {
    $superRole = Role::query()->firstOrCreate(['slug' => Role::SUPERUSER_SLUG], ['name' => 'Superusuario']);
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    $this->actingAs($superuser)
        ->get('/ambulatories?status=active')
        ->assertRedirect('/health-centers?tab=branches&status=active');

    $this->actingAs($superuser)
        ->get('/hospital-rooms')
        ->assertRedirect('/health-centers?tab=spaces&space_type=room');

    $this->actingAs($superuser)
        ->get('/consulting-rooms')
        ->assertRedirect('/health-centers?tab=spaces&space_type=office');

    // Shared sidebar modules contain health-centers and exclude deprecated slugs
    $this->actingAs($superuser)
        ->get('/health-centers')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.accessibleModules', fn ($mods): bool => in_array('health-centers', collect($mods)->all(), true)
                && ! in_array('ambulatories', collect($mods)->all(), true)
                && ! in_array('hospital-rooms', collect($mods)->all(), true)
                && ! in_array('consulting-rooms', collect($mods)->all(), true))
        );

    // Unauthorized patient receives 403 on legacy routes
    $patientRole = Role::query()->firstOrCreate(['slug' => 'paciente'], ['name' => 'Paciente']);
    $patient = User::factory()->create(['active_role_id' => $patientRole->id]);
    $patient->roles()->sync([$patientRole->id]);

    $this->actingAs($patient)->get('/ambulatories')->assertForbidden();
    $this->actingAs($patient)->get('/hospital-rooms')->assertForbidden();
    $this->actingAs($patient)->get('/consulting-rooms')->assertForbidden();
});
