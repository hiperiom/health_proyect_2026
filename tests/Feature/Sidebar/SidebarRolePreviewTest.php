<?php

use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function createPreviewRole(string $slug, string $name): Role
{
    return Role::query()->firstOrCreate(
        ['slug' => $slug],
        ['name' => $name],
    );
}

function createPreviewUserWithRoles(array $roles, Role $activeRole): User
{
    $user = User::factory()->create([
        'active_role_id' => $activeRole->id,
    ]);
    $user->roles()->sync(array_map(static fn (Role $role): int => $role->id, $roles));

    return $user;
}

it('shares ordered role menu previews with canonical homeUrl only for an active superuser', function (): void {
    $superRole = createPreviewRole(Role::SUPERUSER_SLUG, 'Superusuario');
    $adminRole = createPreviewRole('administrador', 'Administrador');
    $doctorRole = createPreviewRole('doctor', 'Doctor');
    $nurseRole = createPreviewRole('enfermeria', 'Enfermería');
    $assistanceRole = createPreviewRole('asistencial', 'Asistencial');
    $patientRole = createPreviewRole('paciente', 'Paciente');
    $customRole = createPreviewRole('farmacia-jefe', 'Farmacia Jefe');

    $usersModule = Module::query()->firstOrCreate(['name' => 'users'], ['display_name' => 'Usuarios']);
    $appointmentsModule = Module::query()->firstOrCreate(['name' => 'new-appointment'], ['display_name' => 'Nueva Cita']);

    $adminRole->modules()->syncWithoutDetaching([$usersModule->id]);
    $doctorRole->modules()->syncWithoutDetaching([$appointmentsModule->id]);
    $patientRole->modules()->syncWithoutDetaching([$appointmentsModule->id]);

    $superuser = createPreviewUserWithRoles([$superRole], $superRole);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('sidebarRolePreviews', fn (Assert $previews) => $previews
                ->where('0.slug', 'administrador')
                ->where('0.homeUrl', '/dashboard/administrador')
                ->where('1.slug', 'doctor')
                ->where('1.homeUrl', '/dashboard/doctor')
                ->where('2.slug', 'enfermeria')
                ->where('2.homeUrl', '/dashboard/enfermeria')
                ->where('3.slug', 'asistencial')
                ->where('3.homeUrl', '/dashboard/asistencial')
                ->where('4.slug', 'paciente')
                ->where('4.homeUrl', '/dashboard/paciente')
                ->etc()
            )
            ->where('sidebarRolePreviews', function ($previews) use ($customRole, $nurseRole, $assistanceRole): bool {
                $items = collect($previews);
                $slugs = $items->pluck('slug')->all();

                expect($slugs)->not->toContain(Role::SUPERUSER_SLUG)
                    ->and($slugs)->toContain($customRole->slug)
                    ->and($slugs)->toContain($nurseRole->slug)
                    ->and($slugs)->toContain($assistanceRole->slug);

                $doctorPreview = $items->firstWhere('slug', 'doctor');
                $patientPreview = $items->firstWhere('slug', 'paciente');
                $customIndex = array_search($customRole->slug, $slugs, true);
                $patientIndex = array_search('paciente', $slugs, true);

                expect($doctorPreview['accessibleModules'])->toContain('new-appointment')
                    ->and($patientPreview['accessibleModules'])->toContain('new-appointment')
                    ->and($customIndex)->toBeGreaterThan($patientIndex);

                return true;
            })
        );
});

it('excludes superuser-only and consolidated infrastructure modules from role menu previews', function (): void {
    $superRole = createPreviewRole(Role::SUPERUSER_SLUG, 'Superusuario');
    $doctorRole = createPreviewRole('doctor', 'Doctor');

    $rolesModule = Module::query()->firstOrCreate(['name' => 'roles'], ['display_name' => 'Roles']);
    $permissionsModule = Module::query()->firstOrCreate(['name' => 'permissions'], ['display_name' => 'Permisos']);
    $modulesModule = Module::query()->firstOrCreate(['name' => 'modules'], ['display_name' => 'Módulos']);
    $ambulatoriesModule = Module::query()->firstOrCreate(['name' => 'ambulatories'], ['display_name' => 'Ambulatorios']);
    $hospitalRoomsModule = Module::query()->firstOrCreate(['name' => 'hospital-rooms'], ['display_name' => 'Habitaciones']);
    $consultingRoomsModule = Module::query()->firstOrCreate(['name' => 'consulting-rooms'], ['display_name' => 'Consultorios']);
    $recordsModule = Module::query()->firstOrCreate(['name' => 'medical-records'], ['display_name' => 'Historias Médicas']);

    $doctorRole->modules()->sync([
        $rolesModule->id,
        $permissionsModule->id,
        $modulesModule->id,
        $ambulatoriesModule->id,
        $hospitalRoomsModule->id,
        $consultingRoomsModule->id,
        $recordsModule->id,
    ]);

    $superuser = createPreviewUserWithRoles([$superRole], $superRole);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarRolePreviews', function ($previews): bool {
                $doctorPreview = collect($previews)->firstWhere('slug', 'doctor');

                expect($doctorPreview)->not->toBeNull()
                    ->and($doctorPreview['accessibleModules'])->toBe(['medical-records']);

                return true;
            })
        );
});

it('returns empty sidebarRolePreviews for non-superuser active roles', function (string $slug, string $name, string $route): void {
    $role = createPreviewRole($slug, $name);
    $dashboardModule = Module::query()->firstOrCreate(
        ['name' => $slug === 'paciente' ? 'patient-dashboard' : 'admin-dashboard'],
        ['display_name' => 'Dashboard'],
    );
    $role->modules()->syncWithoutDetaching([$dashboardModule->id]);

    $user = createPreviewUserWithRoles([$role], $role);

    $this->actingAs($user)
        ->get($route)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarRolePreviews', [])
        );
})->with([
    'doctor' => ['doctor', 'Doctor', '/dashboard/doctor'],
    'administrador' => ['administrador', 'Administrador', '/dashboard/administrador'],
    'paciente' => ['paciente', 'Paciente', '/dashboard/paciente'],
]);

it('returns empty sidebarRolePreviews when a multi-role superuser is acting as paciente', function (): void {
    $superRole = createPreviewRole(Role::SUPERUSER_SLUG, 'Superusuario');
    $patientRole = createPreviewRole('paciente', 'Paciente');

    $user = createPreviewUserWithRoles([$superRole, $patientRole], $patientRole);

    $this->actingAs($user)
        ->get('/dashboard/paciente')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.isSuperuser', false)
            ->where('sidebarRolePreviews', [])
        );
});

it('reflects updated role module assignments immediately in sidebarRolePreviews', function (): void {
    $superRole = createPreviewRole(Role::SUPERUSER_SLUG, 'Superusuario');
    $nurseRole = createPreviewRole('enfermeria', 'Enfermería');
    $nursingCareModule = Module::query()->firstOrCreate(['name' => 'nursing-care'], ['display_name' => 'Enfermería']);

    $nurseRole->modules()->sync([]);

    $superuser = createPreviewUserWithRoles([$superRole], $superRole);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarRolePreviews', function ($previews): bool {
                $nursePreview = collect($previews)->firstWhere('slug', 'enfermeria');

                expect($nursePreview['accessibleModules'])->toBe([]);

                return true;
            })
        );

    $nurseRole->modules()->sync([$nursingCareModule->id]);

    $this->actingAs($superuser)
        ->get('/dashboard/superusuario')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('sidebarRolePreviews', function ($previews): bool {
                $nursePreview = collect($previews)->firstWhere('slug', 'enfermeria');

                expect($nursePreview['accessibleModules'])->toBe(['nursing-care']);

                return true;
            })
        );
});
