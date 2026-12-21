<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $now = now();

        DB::table('modules')
            ->where('name', 'doctor-directory')
            ->update([
                'display_name' => 'Directorio Médico',
                'description' => 'Explora centros de salud, sucursales, especialidades y médicos con horarios y disponibilidad para agendar citas.',
                'updated_at' => $now,
            ]);

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->where('slug', 'doctor-directory.read')
                ->update([
                    'description' => 'View the Directorio Médico catalog, schedules, and appointment availability',
                    'updated_at' => $now,
                ]);
        }

        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('roles_modules')
            || ! Schema::hasTable('roles_modules_permissions')
        ) {
            return;
        }

        $roleId = DB::table('roles')->where('slug', 'paciente')->value('id');
        $moduleId = DB::table('modules')->where('name', 'doctor-directory')->value('id');
        $permissionId = DB::table('permissions')->where('slug', 'doctor-directory.read')->value('id');

        if ($roleId === null || $moduleId === null || $permissionId === null) {
            return;
        }

        DB::transaction(function () use ($roleId, $moduleId, $permissionId, $now): void {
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
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $now = now();

        DB::table('modules')
            ->where('name', 'doctor-directory')
            ->update([
                'display_name' => 'Dashboard Directorio Red de Salud',
                'description' => 'Explora centros de salud, sucursales y médicos de la red, con acceso a la creación de citas.',
                'updated_at' => $now,
            ]);

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')
                ->where('slug', 'doctor-directory.read')
                ->update([
                    'description' => 'View the health network directory and appointment availability',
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

        $roleId = DB::table('roles')->where('slug', 'paciente')->value('id');
        $moduleId = DB::table('modules')->where('name', 'doctor-directory')->value('id');

        if ($roleId === null || $moduleId === null) {
            return;
        }

        DB::transaction(function () use ($roleId, $moduleId): void {
            DB::table('roles_modules_permissions')
                ->where('role_id', $roleId)
                ->where('module_id', $moduleId)
                ->delete();

            DB::table('roles_modules')
                ->where('role_id', $roleId)
                ->where('module_id', $moduleId)
                ->delete();
        });
    }
};
