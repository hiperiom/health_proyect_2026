<?php

use App\Enums\ModuleType;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $module = DB::table('modules')->where('name', 'admin-dashboard')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'admin-dashboard',
                'display_name' => 'Dashboard Administrador',
                'type' => ModuleType::Query->value,
                'description' => 'Centro de mando operativo para administradores institucionales (red de salud, equipo clínico, consultorios, citas, guardias y alertas) sin herramientas de gobernanza del Superusuario.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Dashboard Administrador',
                'type' => ModuleType::Query->value,
                'updated_at' => $now,
            ]);
        }

        $permission = DB::table('permissions')->where('slug', 'admin-dashboard.read')->first();

        if ($permission === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'admin-dashboard.read',
                'module' => 'admin-dashboard',
                'description' => 'View the operational Dashboard Administrador tailored for non-superuser administrators',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $permissionId = $permission->id;
        }

        $targetRoleSlugs = [Role::SUPERUSER_SLUG, 'administrador'];
        $roles = DB::table('roles')->whereIn('slug', $targetRoleSlugs)->get(['id']);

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
        $module = DB::table('modules')->where('name', 'admin-dashboard')->first();

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        DB::table('permissions')->where('slug', 'admin-dashboard.read')->delete();
    }
};
