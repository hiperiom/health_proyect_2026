<?php

use App\Enums\ModuleType;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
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
        $moduleId = DB::table('modules')->where('name', 'system-parameters')->value('id');

        if ($moduleId === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'system-parameters',
                'display_name' => 'Parámetros del Sistema',
                'type' => ModuleType::Update->value,
                'description' => 'Configuración general del sistema, incluyendo identidad y nombre de la aplicación.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Parámetros del Sistema',
                'type' => ModuleType::Update->value,
                'description' => 'Configuración general del sistema, incluyendo identidad y nombre de la aplicación.',
                'updated_at' => $now,
            ]);
        }

        $actions = [
            [
                'name' => 'View',
                'slug' => 'system-parameters.read',
                'description' => 'View system parameters and general application settings',
            ],
            [
                'name' => 'Update',
                'slug' => 'system-parameters.update',
                'description' => 'Update system parameters such as the application name',
            ],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $existingId = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $existingId ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => 'system-parameters',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_modules') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        $roles = DB::table('roles')
            ->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])
            ->get(['id']);

        foreach ($roles as $role) {
            if (! DB::table('roles_modules')
                ->where('role_id', $role->id)
                ->where('module_id', $moduleId)
                ->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($permissionIds as $permissionId) {
                if (! DB::table('roles_modules_permissions')
                    ->where('role_id', $role->id)
                    ->where('module_id', $moduleId)
                    ->where('permission_id', $permissionId)
                    ->exists()) {
                    DB::table('roles_modules_permissions')->insert([
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $moduleId = DB::table('modules')->where('name', 'system-parameters')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'system-parameters')->delete();
            }

            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
