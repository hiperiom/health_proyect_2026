<?php

use App\Services\Sidebar\SidebarVisibilityService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modules') || ! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();

        $modules = [
            [
                'name' => 'patient-registration',
                'display_name' => 'Registro de Pacientes',
                'type' => 'registro',
                'description' => 'Registro interno de nuevos pacientes con datos clínicos completos y envío automático de enlace para establecer contraseña.',
            ],
            [
                'name' => 'emergency-care',
                'display_name' => 'Atención de Emergencia',
                'type' => 'crud',
                'description' => 'Registro y gestión de atenciones de emergencia y primeros auxilios con equipo médico y de enfermería, soporte a pacientes no identificados (NN) y vínculo automático con historia clínica.',
            ],
        ];

        $permissions = [
            [
                'name' => 'View',
                'slug' => 'patient-registration.read',
                'module' => 'patient-registration',
                'description' => 'Access the internal patient registration form and recent registrations',
            ],
            [
                'name' => 'Create',
                'slug' => 'patient-registration.create',
                'module' => 'patient-registration',
                'description' => 'Register new patients internally and send password setup links',
            ],
            [
                'name' => 'View',
                'slug' => 'emergency-care.read',
                'module' => 'emergency-care',
                'description' => 'View emergency care events, triage, and assigned clinical team',
            ],
            [
                'name' => 'Create',
                'slug' => 'emergency-care.create',
                'module' => 'emergency-care',
                'description' => 'Register new emergency care events and first aid interventions',
            ],
            [
                'name' => 'Update',
                'slug' => 'emergency-care.update',
                'module' => 'emergency-care',
                'description' => 'Update emergency care status, clinical notes, team, and link unidentified patients',
            ],
            [
                'name' => 'Delete',
                'slug' => 'emergency-care.delete',
                'module' => 'emergency-care',
                'description' => 'Soft-delete emergency care event records',
            ],
        ];

        $roleAssignments = [
            'patient-registration' => ['superusuario', 'administrador', 'asistencial'],
            'emergency-care' => ['superusuario', 'administrador', 'asistencial', 'doctor', 'enfermeria'],
        ];

        DB::transaction(function () use ($modules, $permissions, $roleAssignments, $now): void {
            foreach ($modules as $mod) {
                $existing = DB::table('modules')->where('name', $mod['name'])->first();

                if ($existing !== null) {
                    DB::table('modules')->where('id', $existing->id)->update([
                        'display_name' => $mod['display_name'],
                        'type' => $mod['type'],
                        'description' => $mod['description'],
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('modules')->insert([
                        'name' => $mod['name'],
                        'display_name' => $mod['display_name'],
                        'type' => $mod['type'],
                        'description' => $mod['description'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }

            foreach ($permissions as $perm) {
                if (DB::table('permissions')->where('slug', $perm['slug'])->exists()) {
                    continue;
                }

                DB::table('permissions')->insert([
                    'name' => $perm['name'],
                    'slug' => $perm['slug'],
                    'module' => $perm['module'],
                    'description' => $perm['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (
                ! Schema::hasTable('roles')
                || ! Schema::hasTable('roles_modules')
                || ! Schema::hasTable('roles_modules_permissions')
            ) {
                return;
            }

            foreach ($roleAssignments as $moduleName => $roleSlugs) {
                $moduleId = DB::table('modules')->where('name', $moduleName)->value('id');

                if ($moduleId === null) {
                    continue;
                }

                $permissionIds = DB::table('permissions')
                    ->where('module', $moduleName)
                    ->pluck('id')
                    ->all();

                foreach ($roleSlugs as $roleSlug) {
                    $roleId = DB::table('roles')->where('slug', $roleSlug)->value('id');

                    if ($roleId === null) {
                        continue;
                    }

                    DB::table('roles_modules')->insertOrIgnore([
                        'role_id' => $roleId,
                        'module_id' => $moduleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    foreach ($permissionIds as $permissionId) {
                        DB::table('roles_modules_permissions')->insertOrIgnore([
                            'role_id' => $roleId,
                            'module_id' => $moduleId,
                            'permission_id' => $permissionId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }

            if (Schema::hasTable('sidebar_item_visibilities')) {
                DB::table('sidebar_item_visibilities')
                    ->where('item_key', 'stub:patient-registration')
                    ->delete();
            }
        });

        Cache::forget(SidebarVisibilityService::CACHE_KEY);
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $moduleNames = ['patient-registration', 'emergency-care'];

        DB::transaction(function () use ($moduleNames): void {
            $moduleIds = DB::table('modules')->whereIn('name', $moduleNames)->pluck('id')->all();

            if ($moduleIds !== []) {
                if (Schema::hasTable('roles_modules_permissions')) {
                    DB::table('roles_modules_permissions')->whereIn('module_id', $moduleIds)->delete();
                }

                if (Schema::hasTable('roles_modules')) {
                    DB::table('roles_modules')->whereIn('module_id', $moduleIds)->delete();
                }
            }

            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->whereIn('module', $moduleNames)->delete();
            }

            DB::table('modules')->whereIn('name', $moduleNames)->delete();
        });

        Cache::forget(SidebarVisibilityService::CACHE_KEY);
    }
};
