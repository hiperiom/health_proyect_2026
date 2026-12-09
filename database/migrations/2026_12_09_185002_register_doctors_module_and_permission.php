<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        $moduleId = DB::table('modules')
            ->where('name', 'doctors')
            ->value('id');

        if ($moduleId === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'doctors',
                'display_name' => 'Doctores',
                'description' => 'Gestión integral de doctores, especialidades médicas, títulos profesionales y firma digital.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            DB::table('modules')
                ->where('id', $moduleId)
                ->update([
                    'display_name' => 'Doctores',
                    'description' => 'Gestión integral de doctores, especialidades médicas, títulos profesionales y firma digital.',
                    'updated_at' => $now,
                ]);
        }

        $permissions = [
            ['name' => 'View', 'slug' => 'doctors.read', 'description' => 'View the Doctores list and details'],
            ['name' => 'Create', 'slug' => 'doctors.create', 'description' => 'Create new Doctores'],
            ['name' => 'Update', 'slug' => 'doctors.update', 'description' => 'Edit existing Doctores'],
            ['name' => 'Delete', 'slug' => 'doctors.delete', 'description' => 'Delete Doctores'],
        ];

        $permissionIds = [];

        foreach ($permissions as $perm) {
            $permId = DB::table('permissions')
                ->where('slug', $perm['slug'])
                ->value('id');

            if ($permId === null) {
                $permId = DB::table('permissions')->insertGetId([
                    'name' => $perm['name'],
                    'slug' => $perm['slug'],
                    'module' => 'doctors',
                    'description' => $perm['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $permissionIds[] = $permId;
        }

        $roleIds = DB::table('roles')
            ->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])
            ->pluck('id');

        foreach ($roleIds as $roleId) {
            DB::table('roles_modules')->insertOrIgnore([
                'role_id' => $roleId,
                'module_id' => $moduleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($permissionIds as $permissionId) {
                DB::table('roles_modules_permissions')->insertOrIgnore([
                    'role_id' => $roleId,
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
        $moduleId = DB::table('modules')->where('name', 'doctors')->value('id');
        $permissionIds = DB::table('permissions')->where('module', 'doctors')->pluck('id');

        if ($moduleId !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            DB::table('modules')->where('id', $moduleId)->delete();
        }

        if ($permissionIds->isNotEmpty()) {
            DB::table('users_permissions')->whereIn('permission_id', $permissionIds)->delete();
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }
    }
};
