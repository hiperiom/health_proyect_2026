<?php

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

        $module = DB::table('modules')->where('name', 'audit-logs')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'audit-logs',
                'display_name' => 'Auditoría',
                'description' => 'Registro de auditoría y trazabilidad de operaciones del sistema.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = (int) $module->id;
        }

        $permission = DB::table('permissions')->where('slug', 'audit-logs.read')->first();

        if ($permission === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'audit-logs.read',
                'module' => 'audit-logs',
                'description' => 'View system audit logs',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $permissionId = (int) $permission->id;
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_modules') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        $roles = DB::table('roles')
            ->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])
            ->get(['id']);

        foreach ($roles as $role) {
            $hasModule = DB::table('roles_modules')
                ->where('role_id', $role->id)
                ->where('module_id', $moduleId)
                ->exists();

            if (! $hasModule) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $hasPermission = DB::table('roles_modules_permissions')
                ->where('role_id', $role->id)
                ->where('module_id', $moduleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $hasPermission) {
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

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $module = DB::table('modules')->where('name', 'audit-logs')->first();
        $permission = Schema::hasTable('permissions')
            ? DB::table('permissions')->where('slug', 'audit-logs.read')->first()
            : null;

        if ($module !== null && Schema::hasTable('roles_modules_permissions')) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
        }

        if ($module !== null && Schema::hasTable('roles_modules')) {
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
        }

        if ($permission !== null) {
            DB::table('permissions')->where('id', $permission->id)->delete();
        }

        if ($module !== null) {
            DB::table('modules')->where('id', $module->id)->delete();
        }
    }
};
