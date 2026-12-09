<?php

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
        $moduleId = DB::table('modules')->where('name', 'parishes')->value('id');

        if ($moduleId === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'parishes',
                'display_name' => 'Parroquias',
                'description' => 'Gestión y administración de Parroquias.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $actions = [
            ['name' => 'View',   'slug' => 'parishes.read',   'description' => 'View the Parroquias list and details'],
            ['name' => 'Create', 'slug' => 'parishes.create', 'description' => 'Create new Parroquias'],
            ['name' => 'Update', 'slug' => 'parishes.update', 'description' => 'Edit existing Parroquias'],
            ['name' => 'Delete', 'slug' => 'parishes.delete', 'description' => 'Delete Parroquias'],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $existingId = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $existingId ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => 'parishes',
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

        $moduleId = DB::table('modules')->where('name', 'parishes')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'parishes')->delete();
            }

            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
