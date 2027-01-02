<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('modules')) {
            return;
        }

        $doctorRoleId = DB::table('roles')->where('slug', 'doctor')->value('id');
        $moduleId = DB::table('modules')->where('name', 'staff-attendance')->value('id');

        if ($doctorRoleId === null || $moduleId === null) {
            return;
        }

        if (Schema::hasTable('roles_modules_permissions')) {
            DB::table('roles_modules_permissions')
                ->where('role_id', $doctorRoleId)
                ->where('module_id', $moduleId)
                ->delete();
        }

        if (Schema::hasTable('roles_modules')) {
            DB::table('roles_modules')
                ->where('role_id', $doctorRoleId)
                ->where('module_id', $moduleId)
                ->delete();
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('modules')) {
            return;
        }

        $doctorRoleId = DB::table('roles')->where('slug', 'doctor')->value('id');
        $moduleId = DB::table('modules')->where('name', 'staff-attendance')->value('id');

        if ($doctorRoleId === null || $moduleId === null) {
            return;
        }

        $now = now();

        if (
            Schema::hasTable('roles_modules')
            && ! DB::table('roles_modules')
                ->where('role_id', $doctorRoleId)
                ->where('module_id', $moduleId)
                ->exists()
        ) {
            DB::table('roles_modules')->insert([
                'role_id' => $doctorRoleId,
                'module_id' => $moduleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')
            ->where('slug', 'staff-attendance.read')
            ->value('id');

        if (
            $permissionId !== null
            && ! DB::table('roles_modules_permissions')
                ->where('role_id', $doctorRoleId)
                ->where('module_id', $moduleId)
                ->where('permission_id', $permissionId)
                ->exists()
        ) {
            DB::table('roles_modules_permissions')->insert([
                'role_id' => $doctorRoleId,
                'module_id' => $moduleId,
                'permission_id' => $permissionId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
