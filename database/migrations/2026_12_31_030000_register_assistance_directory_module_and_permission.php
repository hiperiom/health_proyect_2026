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

        $module = [
            'name' => 'assistance-directory',
            'display_name' => 'Directorio Asistencial',
            'type' => 'consulta',
            'description' => 'Consulta por sucursal de especialidades, médicos, pacientes citados y cupos disponibles por día.',
        ];

        $permission = [
            'name' => 'View',
            'slug' => 'assistance-directory.read',
            'module' => 'assistance-directory',
            'description' => 'View branch specialties, doctors, booked patients, and remaining daily turns in read-only mode',
        ];

        $roleSlugs = ['superusuario', 'asistencial'];

        DB::transaction(function () use ($module, $permission, $roleSlugs, $now): void {
            $existing = DB::table('modules')->where('name', $module['name'])->first();

            if ($existing !== null) {
                DB::table('modules')->where('id', $existing->id)->update([
                    'display_name' => $module['display_name'],
                    'type' => $module['type'],
                    'description' => $module['description'],
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('modules')->insert([
                    'name' => $module['name'],
                    'display_name' => $module['display_name'],
                    'type' => $module['type'],
                    'description' => $module['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! DB::table('permissions')->where('slug', $permission['slug'])->exists()) {
                DB::table('permissions')->insert([
                    'name' => $permission['name'],
                    'slug' => $permission['slug'],
                    'module' => $permission['module'],
                    'description' => $permission['description'],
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

            $moduleId = DB::table('modules')->where('name', $module['name'])->value('id');
            $permissionId = DB::table('permissions')->where('slug', $permission['slug'])->value('id');

            if ($moduleId === null || $permissionId === null) {
                return;
            }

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

                DB::table('roles_modules_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
                    'module_id' => $moduleId,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        Cache::forget(SidebarVisibilityService::CACHE_KEY);
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        DB::transaction(function (): void {
            $moduleId = DB::table('modules')->where('name', 'assistance-directory')->value('id');

            if ($moduleId !== null) {
                if (Schema::hasTable('roles_modules_permissions')) {
                    DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
                }

                if (Schema::hasTable('roles_modules')) {
                    DB::table('roles_modules')->where('module_id', $moduleId)->delete();
                }
            }

            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'assistance-directory')->delete();
            }

            DB::table('modules')->where('name', 'assistance-directory')->delete();
        });

        Cache::forget(SidebarVisibilityService::CACHE_KEY);
    }
};
