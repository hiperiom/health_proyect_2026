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

        $module = DB::table('modules')->where('name', 'patient-tracking')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'patient-tracking',
                'display_name' => 'Seguimiento de Pacientes',
                'type' => ModuleType::Query->value,
                'description' => 'Monitoreo y seguimiento clínico de pacientes en tiempo real por ubicación, riesgo y episodio.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Seguimiento de Pacientes',
                'type' => ModuleType::Query->value,
                'description' => 'Monitoreo y seguimiento clínico de pacientes en tiempo real por ubicación, riesgo y episodio.',
                'updated_at' => $now,
            ]);
        }

        $permission = DB::table('permissions')->where('slug', 'patient-tracking.read')->first();

        if ($permission === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'patient-tracking.read',
                'module' => 'patient-tracking',
                'description' => 'View the Seguimiento de Pacientes monitoring board',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $permissionId = $permission->id;
        }

        $targetSlugs = [Role::SUPERUSER_SLUG, 'administrador', 'doctor', 'enfermeria', 'asistencial'];
        $roles = DB::table('roles')->whereIn('slug', $targetSlugs)->get(['id']);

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
        $module = DB::table('modules')->where('name', 'patient-tracking')->first();
        $permission = DB::table('permissions')->where('slug', 'patient-tracking.read')->first();

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        if ($permission !== null) {
            DB::table('permissions')->where('id', $permission->id)->delete();
        }
    }
};
