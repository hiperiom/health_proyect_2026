<?php

declare(strict_types=1);

use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

function makeRoleUserForAttendanceAccess(string $roleSlug, string $roleName): User
{
    $role = Role::query()->firstOrCreate(['slug' => $roleSlug], ['name' => $roleName]);
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'active_role_id' => $role->id,
    ]);
    $user->roles()->sync([$role->id]);

    return $user;
}

it('denies staff-attendance routes and permissions for active doctor role', function (): void {
    $doctor = makeRoleUserForAttendanceAccess('doctor', 'Doctor');
    $doctorRole = Role::query()->where('slug', 'doctor')->firstOrFail();

    $module = Module::query()->firstOrCreate(
        ['name' => 'staff-attendance'],
        ['display_name' => 'Control de Asistencia', 'type' => 'crud']
    );
    $readPermission = Permission::query()->firstOrCreate(
        ['slug' => 'staff-attendance.read'],
        ['name' => 'View', 'module' => 'staff-attendance']
    );

    DB::table('roles_modules')->updateOrInsert(
        ['role_id' => $doctorRole->id, 'module_id' => $module->id],
        ['created_at' => now(), 'updated_at' => now()]
    );
    DB::table('roles_modules_permissions')->updateOrInsert(
        ['role_id' => $doctorRole->id, 'module_id' => $module->id, 'permission_id' => $readPermission->id],
        ['created_at' => now(), 'updated_at' => now()]
    );

    expect($doctor->permissionSlugs())
        ->not->toContain('staff-attendance.read')
        ->not->toContain('staff-attendance.manage');
    expect(Gate::forUser($doctor)->allows('viewStaffAttendance'))->toBeFalse();
    expect(Gate::forUser($doctor)->allows('manageStaffAttendance'))->toBeFalse();

    $this->actingAs($doctor)->get('/staff-attendance')->assertForbidden();
    $this->actingAs($doctor)->get('/dashboard/doctor/staff-attendance')->assertForbidden();
});

it('preserves viewStaffAttendance access for non-doctor roles with staff-attendance.read', function (string $roleSlug, string $roleName): void {
    $user = makeRoleUserForAttendanceAccess($roleSlug, $roleName);

    expect(Gate::forUser($user)->allows('viewStaffAttendance'))->toBeTrue();
})->with([
    'enfermeria' => ['enfermeria', 'Enfermería'],
    'administrador' => ['administrador', 'Administrador'],
    'superusuario' => [Role::SUPERUSER_SLUG, 'Superusuario'],
]);
