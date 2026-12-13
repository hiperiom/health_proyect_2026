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

        if (DB::table('modules')->where('name', 'appointment-organizer')->exists()) {
            DB::table('modules')
                ->where('name', 'appointment-organizer')
                ->update([
                    'description' => 'Planificación dinámica de agendas médicas, bloques de horario, descansos, cupos públicos/privados y consulta de días no laborables.',
                    'updated_at' => $now,
                ]);
        }

        $moduleId = DB::table('modules')->where('name', 'non-working-days')->value('id');

        if ($moduleId === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'non-working-days',
                'display_name' => 'Calendario de Días No Laborables',
                'type' => ModuleType::Crud->value,
                'description' => 'Administración del calendario de días festivos, vacaciones médicas y bloqueos administrativos no laborables.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Calendario de Días No Laborables',
                'type' => ModuleType::Crud->value,
                'description' => 'Administración del calendario de días festivos, vacaciones médicas y bloqueos administrativos no laborables.',
                'updated_at' => $now,
            ]);
        }

        $actions = [
            [
                'name' => 'View',
                'slug' => 'non-working-days.read',
                'description' => 'View the non-working days calendar and details',
            ],
            [
                'name' => 'Create',
                'slug' => 'non-working-days.create',
                'description' => 'Register new non-working days, holidays, and administrative blocks',
            ],
            [
                'name' => 'Update',
                'slug' => 'non-working-days.update',
                'description' => 'Update existing non-working days',
            ],
            [
                'name' => 'Delete',
                'slug' => 'non-working-days.delete',
                'description' => 'Delete non-working days',
            ],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $existingId = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $existingId ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => 'non-working-days',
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

        $moduleId = DB::table('modules')->where('name', 'non-working-days')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'non-working-days')->delete();
            }

            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
