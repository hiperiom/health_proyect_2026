<?php

use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function createModule(string $name): Module
{
    return Module::query()->create([
        'name' => $name,
        'display_name' => ucfirst($name),
        'description' => 'Gestión de '.$name,
    ]);
}

it('renders the error page when the active role lacks access to a module', function () {
    createModule('users');

    $role = Role::factory()->create(['slug' => 'recepcionista']);
    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    actingAs($user)
        ->get('/users')
        ->assertForbidden()
        ->assertInertia(
            fn ($page) => $page
                ->component('errors/ErrorPage')
                ->where('status', 403)
                ->where('message', 'No tienes acceso a este módulo.')
        );
});

it('renders the error page with the unauthenticated design for missing routes', function () {
    get('/ruta-inexistente')
        ->assertNotFound()
        ->assertInertia(
            fn ($page) => $page
                ->component('errors/ErrorPage')
                ->where('status', 404)
        );
});

it('keeps module access working for the superusuario', function () {
    createModule('users');

    $role = Role::query()->firstOrCreate(
        ['slug' => 'superusuario'],
        ['name' => 'Superusuario']
    );
    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    actingAs($user)
        ->get('/users')
        ->assertOk();
});

it('governs patient access strictly by role module assignments and blocks unassigned or superuser modules', function () {
    $patientModule = Module::query()->firstOrCreate(
        ['name' => 'patient-dashboard'],
        ['display_name' => 'Dashboard Pacientes']
    );
    $newApptModule = Module::query()->firstOrCreate(
        ['name' => 'new-appointment'],
        ['display_name' => 'Nueva Cita']
    );
    $rolesModule = createModule('roles');
    createModule('users');
    createModule('states');

    $patientRead = Permission::query()->firstOrCreate(
        ['slug' => 'patient-dashboard.read'],
        ['name' => 'View', 'module' => 'patient-dashboard']
    );
    $apptRead = Permission::query()->firstOrCreate(
        ['slug' => 'new-appointment.read'],
        ['name' => 'View', 'module' => 'new-appointment']
    );

    $role = Role::query()->firstOrCreate(
        ['slug' => 'paciente'],
        ['name' => 'Paciente']
    );

    // Even if `roles` is attached to `paciente`, it must be stripped and forbidden.
    $role->modules()->sync([$patientModule->id, $newApptModule->id, $rolesModule->id]);
    foreach ([[$patientModule->id, $patientRead->id], [$newApptModule->id, $apptRead->id]] as [$mId, $pId]) {
        DB::table('roles_modules_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'module_id' => $mId,
            'permission_id' => $pId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    actingAs($user)
        ->get('/patient-dashboard')
        ->assertOk()
        ->assertInertia(
            fn ($page) => $page->where(
                'auth.accessibleModules',
                fn ($mods): bool => collect($mods)->sort()->values()->all() === ['new-appointment', 'patient-dashboard']
            )
        );

    actingAs($user)->get('/new-appointment')->assertOk();
    actingAs($user)->get('/users')->assertForbidden();
    actingAs($user)->get('/states')->assertForbidden();
    actingAs($user)->get('/roles')->assertForbidden();
    actingAs($user)->get('/cashier-pos')->assertForbidden();
    actingAs($user)->get('/dashboard')->assertRedirect(route('patient-dashboard.index'));
});

it('reserves the roles administration to an active superusuario', function () {
    $rolesModule = createModule('roles');

    $role = Role::factory()->create(['slug' => 'recepcionista']);
    $role->modules()->sync([$rolesModule->id]);

    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    // Even with the module assigned, only an active superusuario may
    // open the system administration modules.
    actingAs($user)->get('/roles')->assertForbidden();

    $superRole = Role::query()->firstOrCreate(
        ['slug' => 'superusuario'],
        ['name' => 'Superusuario']
    );
    $superuser = User::factory()->create(['active_role_id' => $superRole->id]);
    $superuser->roles()->sync([$superRole->id]);

    actingAs($superuser)->get('/roles')->assertOk();
});

it('gates states and municipalities by module assignment', function () {
    $statesModule = createModule('states');
    $municipalitiesModule = createModule('municipalities');

    $role = Role::factory()->create(['slug' => 'recepcionista']);
    $user = User::factory()->create(['active_role_id' => $role->id]);
    $user->roles()->sync([$role->id]);

    actingAs($user)->get('/states')->assertForbidden();
    actingAs($user)->get('/municipalities')->assertForbidden();

    $role->modules()->sync([$statesModule->id, $municipalitiesModule->id]);

    $statesRead = Permission::query()->firstOrCreate(
        ['slug' => 'states.read'],
        ['name' => 'View', 'module' => 'states']
    );
    $municipalitiesRead = Permission::query()->firstOrCreate(
        ['slug' => 'municipalities.read'],
        ['name' => 'View', 'module' => 'municipalities']
    );

    foreach ([[$statesModule->id, $statesRead->id], [$municipalitiesModule->id, $municipalitiesRead->id]] as [$mId, $pId]) {
        DB::table('roles_modules_permissions')->insertOrIgnore([
            'role_id' => $role->id,
            'module_id' => $mId,
            'permission_id' => $pId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    actingAs($user->fresh())->get('/states')->assertOk();
    actingAs($user->fresh())->get('/municipalities')->assertOk();
});
