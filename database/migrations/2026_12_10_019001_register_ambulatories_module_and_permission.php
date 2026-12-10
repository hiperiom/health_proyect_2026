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
        $now = now();

        $module = DB::table('modules')->where('name', 'ambulatories')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'ambulatories',
                'display_name' => 'Ambulatorios',
                'type' => ModuleType::Crud->value,
                'description' => 'Gestión y administración de ambulatorios, ubicación en Google Maps, fotografía referencial y disponibilidad.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Ambulatorios',
                'type' => ModuleType::Crud->value,
                'description' => 'Gestión y administración de ambulatorios, ubicación en Google Maps, fotografía referencial y disponibilidad.',
                'updated_at' => $now,
            ]);
        }

        $permissionsToRegister = [
            ['name' => 'View', 'slug' => 'ambulatories.read', 'module' => 'ambulatories', 'description' => 'View ambulatories catalog'],
            ['name' => 'Create', 'slug' => 'ambulatories.create', 'module' => 'ambulatories', 'description' => 'Create new ambulatories'],
            ['name' => 'Update', 'slug' => 'ambulatories.update', 'module' => 'ambulatories', 'description' => 'Update ambulatories and toggle active status'],
            ['name' => 'Delete', 'slug' => 'ambulatories.delete', 'module' => 'ambulatories', 'description' => 'Soft-delete ambulatories'],
        ];

        $permissionIds = [];
        foreach ($permissionsToRegister as $permData) {
            $existing = DB::table('permissions')->where('slug', $permData['slug'])->first();

            if ($existing === null) {
                $permissionIds[] = DB::table('permissions')->insertGetId([
                    ...$permData,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $permissionIds[] = $existing->id;
            }
        }

        $roles = DB::table('roles')
            ->whereIn('slug', [Role::SUPERUSER_SLUG, 'administrador'])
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

        if (Schema::hasTable('ambulatories') && DB::table('ambulatories')->count() === 0) {
            DB::table('ambulatories')->insert([
                [
                    'name' => 'Ambulatorio Sede Central Chacao',
                    'description' => 'Sede principal con consulta externa multidisciplinaria, laboratorio clínico, cardiología e imagenología.',
                    'google_maps_url' => 'https://www.google.com/maps?q=10.4959,-66.8537',
                    'image' => null,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => 'Ambulatorio Norte Altamira',
                    'description' => 'Centro ambulatorio especializado en pediatría, medicina interna, vacunación y triaje respiratorio.',
                    'google_maps_url' => 'https://www.google.com/maps?q=10.4962,-66.8489',
                    'image' => null,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => 'Ambulatorio Este Las Mercedes',
                    'description' => 'Unidad ambulatoria de atención rápida, ginecología, dermatología y toma de muestras clínicas.',
                    'google_maps_url' => 'https://www.google.com/maps?q=10.4810,-66.8582',
                    'image' => null,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'name' => 'Ambulatorio Oeste El Paraíso',
                    'description' => 'Centro de atención primaria y seguimiento crónico de pacientes hipertensos y diabéticos.',
                    'google_maps_url' => 'https://www.google.com/maps?q=10.4856,-66.9355',
                    'image' => null,
                    'is_active' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        $module = DB::table('modules')->where('name', 'ambulatories')->first();
        $permissionIds = DB::table('permissions')
            ->where('module', 'ambulatories')
            ->pluck('id');

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        if ($permissionIds->isNotEmpty()) {
            DB::table('permissions')->whereIn('id', $permissionIds)->delete();
        }
    }
};
