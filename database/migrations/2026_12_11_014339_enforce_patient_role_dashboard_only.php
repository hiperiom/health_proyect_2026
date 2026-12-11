<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Restrict the default `paciente` role assignments to:
     *  - `patient-dashboard` (`patient-dashboard.read`)
     *  - `new-appointment` (`new-appointment.read`, `new-appointment.create`) so the
     *    "Agendar cita" button inside Dashboard Pacientes works out of the box.
     *
     * Any other module can be enabled or disabled by a Superusuario in `/roles`.
     */
    public function up(): void
    {
        if (
            ! Schema::hasTable('roles')
            || ! Schema::hasTable('modules')
            || ! Schema::hasTable('permissions')
            || ! Schema::hasTable('roles_modules')
            || ! Schema::hasTable('roles_modules_permissions')
        ) {
            return;
        }

        $roleId = DB::table('roles')->where('slug', 'paciente')->value('id');
        $dashboardModuleId = DB::table('modules')->where('name', 'patient-dashboard')->value('id');
        $dashboardReadPermId = DB::table('permissions')->where('slug', 'patient-dashboard.read')->value('id');

        if ($roleId === null || $dashboardModuleId === null || $dashboardReadPermId === null) {
            return;
        }

        $newApptModuleId = DB::table('modules')->where('name', 'new-appointment')->value('id');
        $newApptPermIds = DB::table('permissions')
            ->whereIn('slug', ['new-appointment.read', 'new-appointment.create'])
            ->pluck('id')
            ->all();

        $allowedModuleIds = array_values(array_filter([$dashboardModuleId, $newApptModuleId]));
        $now = now();

        DB::transaction(function () use (
            $roleId,
            $dashboardModuleId,
            $dashboardReadPermId,
            $newApptModuleId,
            $newApptPermIds,
            $allowedModuleIds,
            $now,
        ): void {
            DB::table('roles_modules_permissions')
                ->where('role_id', $roleId)
                ->delete();

            DB::table('roles_modules')
                ->where('role_id', $roleId)
                ->whereNotIn('module_id', $allowedModuleIds)
                ->delete();

            foreach ($allowedModuleIds as $modId) {
                DB::table('roles_modules')->insertOrIgnore([
                    'role_id' => $roleId,
                    'module_id' => $modId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('roles_modules_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'module_id' => $dashboardModuleId,
                'permission_id' => $dashboardReadPermId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($newApptModuleId !== null) {
                foreach ($newApptPermIds as $permId) {
                    DB::table('roles_modules_permissions')->insertOrIgnore([
                        'role_id' => $roleId,
                        'module_id' => $newApptModuleId,
                        'permission_id' => $permId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Do not restore old grants; role access is superusuario-configurable.
    }
};
