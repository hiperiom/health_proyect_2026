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
        $moduleId = DB::table('modules')->where('name', 'assistance-staff')->value('id');

        if ($moduleId === null) {
            $payload = [
                'name' => 'assistance-staff',
                'display_name' => 'Personal Asistencial',
                'description' => 'Gestión del personal asistencial, admisiones, logística hospitalaria, áreas y turnos.',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Schema::hasColumn('modules', 'type')) {
                $payload['type'] = ModuleType::Crud->value;
            }

            $moduleId = DB::table('modules')->insertGetId($payload);
        }

        $actions = [
            ['name' => 'View', 'slug' => 'assistance-staff.read', 'description' => 'View the Personal Asistencial list and details'],
            ['name' => 'Create', 'slug' => 'assistance-staff.create', 'description' => 'Create new Personal Asistencial records'],
            ['name' => 'Update', 'slug' => 'assistance-staff.update', 'description' => 'Edit existing Personal Asistencial records'],
            ['name' => 'Delete', 'slug' => 'assistance-staff.delete', 'description' => 'Delete Personal Asistencial records'],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $id = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $id ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => 'assistance-staff',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_modules') || ! Schema::hasTable('roles_modules_permissions')) {
            return;
        }

        $roles = DB::table('roles')->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])->get(['id']);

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

        $moduleId = DB::table('modules')->where('name', 'assistance-staff')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }
            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'assistance-staff')->delete();
            }
            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
