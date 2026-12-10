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

        $module = DB::table('modules')->where('name', 'medical-consultation')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'medical-consultation',
                'display_name' => 'Consulta Médica',
                'type' => ModuleType::Registration->value,
                'description' => 'Registro de consulta médica actual con signos vitales, diagnósticos CIE-11, plan terapéutico y comparación en pantalla dividida con el historial clínico.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Consulta Médica',
                'type' => ModuleType::Registration->value,
                'description' => 'Registro de consulta médica actual con signos vitales, diagnósticos CIE-11, plan terapéutico y comparación en pantalla dividida con el historial clínico.',
                'updated_at' => $now,
            ]);
        }

        $permission = DB::table('permissions')->where('slug', 'medical-consultation.read')->first();

        if ($permission === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'medical-consultation.read',
                'module' => 'medical-consultation',
                'description' => 'View and record medical consultations with split-screen clinical history comparison',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $permissionId = $permission->id;
        }

        $targetSlugs = [Role::SUPERUSER_SLUG, 'administrador', 'doctor', 'enfermeria', 'asistencial'];
        $roles = DB::table('roles')->whereIn('slug', $targetSlugs)->get(['id']);

        foreach ($roles as $role) {
            if (! DB::table('roles_modules')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if (! DB::table('roles_modules_permissions')->where('role_id', $role->id)->where('module_id', $moduleId)->where('permission_id', $permissionId)->exists()) {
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
        $module = DB::table('modules')->where('name', 'medical-consultation')->first();
        $permission = DB::table('permissions')->where('slug', 'medical-consultation.read')->first();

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
