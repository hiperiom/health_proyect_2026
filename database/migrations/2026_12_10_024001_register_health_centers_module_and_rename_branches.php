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

        // 1. Register Centros de Salud module
        $module = DB::table('modules')->where('name', 'health-centers')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'health-centers',
                'display_name' => 'Centros de Salud',
                'type' => ModuleType::Crud->value,
                'description' => 'Gestión de centros de salud (hospitales, clínicas, policlínicas y redes) que pueden agrupar o no múltiples sucursales.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Centros de Salud',
                'type' => ModuleType::Crud->value,
                'description' => 'Gestión de centros de salud (hospitales, clínicas, policlínicas y redes) que pueden agrupar o no múltiples sucursales.',
                'updated_at' => $now,
            ]);
        }

        // 2. Rename existing "Ambulatorios" module display name to "Sucursales"
        DB::table('modules')->where('name', 'ambulatories')->update([
            'display_name' => 'Sucursales',
            'description' => 'Gestión y administración de sucursales, centro de salud padre opcional, ubicación en Google Maps, fotografía referencial y disponibilidad.',
            'updated_at' => $now,
        ]);

        // 3. Register permissions for Centros de Salud
        $permissionsSpec = [
            ['name' => 'View',   'slug' => 'health-centers.read',   'description' => 'View health centers catalog and linked branches'],
            ['name' => 'Create', 'slug' => 'health-centers.create', 'description' => 'Create new health centers'],
            ['name' => 'Update', 'slug' => 'health-centers.update', 'description' => 'Update health centers, linked branches, and active status'],
            ['name' => 'Delete', 'slug' => 'health-centers.delete', 'description' => 'Soft-delete health centers'],
        ];

        $permissionIds = [];

        foreach ($permissionsSpec as $spec) {
            $existing = DB::table('permissions')->where('slug', $spec['slug'])->first();

            if ($existing === null) {
                $permissionIds[] = DB::table('permissions')->insertGetId([
                    'name' => $spec['name'],
                    'slug' => $spec['slug'],
                    'module' => 'health-centers',
                    'description' => $spec['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $permissionIds[] = $existing->id;
            }
        }

        $targetSlugs = [Role::SUPERUSER_SLUG, 'administrador'];
        $roles = DB::table('roles')->whereIn('slug', $targetSlugs)->get(['id']);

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

        // 4. Seed initial Health Centers (some with child branches, one standalone without branches)
        if (DB::table('health_centers')->count() === 0) {
            $metropolitanoId = DB::table('health_centers')->insertGetId([
                'name' => 'Centro Médico Metropolitano Caracas',
                'center_type' => 'red_ambulatoria',
                'tax_id' => 'J-30412980-4',
                'phone' => '+58 212-9054100',
                'email' => 'contacto@metropolitano.medicalapp.com',
                'description' => 'Red integral de atención médica primaria, especialidades, imagenología y urgencias con cobertura en Caracas y Miranda.',
                'google_maps_url' => 'https://www.google.com/maps?q=10.4959,-66.8537',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sanJoseId = DB::table('health_centers')->insertGetId([
                'name' => 'Policlínica Integral San José',
                'center_type' => 'policlinica',
                'tax_id' => 'J-40198231-9',
                'phone' => '+58 212-5518820',
                'email' => 'admision@policlinicasanjose.com',
                'description' => 'Policlínica multidisciplinaria con servicios de hospitalización, cirugía ambulatoria y laboratorio clínico 24 horas.',
                'google_maps_url' => 'https://www.google.com/maps?q=10.4806,-66.9036',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Standalone center without child branches (demonstrates optional relationship)
            DB::table('health_centers')->insert([
                'name' => 'Instituto Diagnóstico Ávila',
                'center_type' => 'centro_diagnostico',
                'tax_id' => 'J-50087412-1',
                'phone' => '+58 212-2639410',
                'email' => 'citas@institutoavila.com',
                'description' => 'Centro especializado en resonancia magnética, tomografía multicorte y laboratorio de alta complejidad (sede única sin sucursales).',
                'google_maps_url' => 'https://www.google.com/maps?q=10.5008,-66.8492',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // Link existing branches (ambulatories) to the two multi-branch health centers
            $existingBranches = DB::table('ambulatories')->orderBy('id')->get(['id', 'name']);
            foreach ($existingBranches as $index => $branch) {
                $targetCenterId = $index < 2 ? $metropolitanoId : ($index === 2 ? $sanJoseId : null);
                if ($targetCenterId !== null) {
                    DB::table('ambulatories')
                        ->where('id', $branch->id)
                        ->update([
                            'health_center_id' => $targetCenterId,
                            'updated_at' => $now,
                        ]);
                }
            }
        }
    }

    public function down(): void
    {
        $module = DB::table('modules')->where('name', 'health-centers')->first();

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        DB::table('permissions')->where('module', 'health-centers')->delete();

        DB::table('modules')->where('name', 'ambulatories')->update([
            'display_name' => 'Ambulatorios',
            'updated_at' => now(),
        ]);
    }
};
