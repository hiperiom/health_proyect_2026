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
        $moduleId = DB::table('modules')->where('name', 'appointment-organizer')->value('id');

        if ($moduleId === null) {
            $payload = [
                'name' => 'appointment-organizer',
                'display_name' => 'Organizador de Citas',
                'description' => 'Planificación dinámica de agendas médicas, bloques de horario, descansos, cupos públicos/privados y días no laborables.',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Schema::hasColumn('modules', 'type')) {
                $payload['type'] = ModuleType::Crud->value;
            }

            $moduleId = DB::table('modules')->insertGetId($payload);
        }

        $actions = [
            ['name' => 'View', 'slug' => 'appointment-organizer.read', 'description' => 'View schedules, slots, and non-working days'],
            ['name' => 'Create', 'slug' => 'appointment-organizer.create', 'description' => 'Create schedules, slots, and non-working days'],
            ['name' => 'Update', 'slug' => 'appointment-organizer.update', 'description' => 'Move, resize, and update schedules and slots'],
            ['name' => 'Delete', 'slug' => 'appointment-organizer.delete', 'description' => 'Delete schedules, slots, and non-working days'],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $id = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $id ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => 'appointment-organizer',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_modules') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        $roles = DB::table('roles')
            ->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador', 'doctor', 'asistencial'])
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

        $moduleId = DB::table('modules')->where('name', 'appointment-organizer')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'appointment-organizer')->delete();
            }
            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
