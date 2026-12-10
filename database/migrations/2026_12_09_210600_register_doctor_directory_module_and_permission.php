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
        $moduleId = DB::table('modules')->where('name', 'doctor-directory')->value('id');

        if ($moduleId === null) {
            $payload = [
                'name' => 'doctor-directory',
                'display_name' => 'Directorio Médico',
                'description' => 'Directorio consultable de especialistas médicos, disponibilidad y perfiles profesionales.',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Schema::hasColumn('modules', 'type')) {
                $payload['type'] = ModuleType::Directory->value;
            }

            $moduleId = DB::table('modules')->insertGetId($payload);
        }

        $permissionId = DB::table('permissions')
            ->where('slug', 'doctor-directory.read')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'name' => 'View',
                'slug' => 'doctor-directory.read',
                'module' => 'doctor-directory',
                'description' => 'View the Directorio Médico directory and profiles',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_modules') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        $roles = DB::table('roles')
            ->whereIn('slug', [
                Role::SUPERUSER_SLUG,
                'administrador',
                'paciente',
                'doctor',
                'enfermeria',
                'asistencial',
            ])
            ->get(['id']);

        foreach ($roles as $role) {
            if (! DB::table('roles_modules')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                DB::table('roles_modules')->insert([
                    'role_id' => $role->id,
                    'module_id' => $moduleId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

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

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $moduleId = DB::table('modules')->where('name', 'doctor-directory')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'doctor-directory')->delete();
            }
            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
