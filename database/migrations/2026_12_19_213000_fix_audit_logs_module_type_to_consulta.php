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

        if (DB::table('modules')->where('name', 'audit-logs')->exists()) {
            DB::table('modules')
                ->where('name', 'audit-logs')
                ->update([
                    'type' => ModuleType::Query->value,
                    'updated_at' => $now,
                ]);
        }

        $geoPermissions = [
            ['name' => 'View',   'slug' => 'states.read',           'module' => 'states',         'description' => 'View the Estados list and details'],
            ['name' => 'Create', 'slug' => 'states.create',         'module' => 'states',         'description' => 'Create new Estados'],
            ['name' => 'Update', 'slug' => 'states.update',         'module' => 'states',         'description' => 'Edit existing Estados'],
            ['name' => 'Delete', 'slug' => 'states.delete',         'module' => 'states',         'description' => 'Delete Estados'],
            ['name' => 'View',   'slug' => 'municipalities.read',   'module' => 'municipalities', 'description' => 'View the Municipios list and details'],
            ['name' => 'Create', 'slug' => 'municipalities.create', 'module' => 'municipalities', 'description' => 'Create new Municipios'],
            ['name' => 'Update', 'slug' => 'municipalities.update', 'module' => 'municipalities', 'description' => 'Edit existing Municipios'],
            ['name' => 'Delete', 'slug' => 'municipalities.delete', 'module' => 'municipalities', 'description' => 'Delete Municipios'],
        ];

        $superuser = DB::table('roles')->where('slug', Role::SUPERUSER_SLUG)->first();
        $moduleIds = DB::table('modules')
            ->whereIn('name', ['states', 'municipalities'])
            ->pluck('id', 'name');

        foreach ($geoPermissions as $row) {
            $existing = DB::table('permissions')->where('slug', $row['slug'])->first();

            if ($existing === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $row['name'],
                    'slug' => $row['slug'],
                    'module' => $row['module'],
                    'description' => $row['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $permissionId = $existing->id;
            }

            $moduleId = $moduleIds->get($row['module']);
            if ($superuser !== null && $moduleId !== null) {
                $linked = DB::table('roles_modules_permissions')
                    ->where('role_id', $superuser->id)
                    ->where('module_id', $moduleId)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $linked) {
                    DB::table('roles_modules_permissions')->insert([
                        'role_id' => $superuser->id,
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
        if (DB::table('modules')->where('name', 'audit-logs')->exists()) {
            DB::table('modules')
                ->where('name', 'audit-logs')
                ->update([
                    'type' => ModuleType::Crud->value,
                    'updated_at' => now(),
                ]);
        }
    }
};
