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

        $moduleId = DB::table('modules')->where('name', 'patient-promotions')->value('id');

        $moduleAttributes = [
            'display_name' => 'Promociones y Ofertas',
            'type' => ModuleType::Crud->value,
            'description' => 'Administración de promociones, campañas preventivas y ofertas destacadas mostradas en el Dashboard de Pacientes.',
            'updated_at' => $now,
        ];

        if ($moduleId === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'patient-promotions',
                ...$moduleAttributes,
                'created_at' => $now,
            ]);
        } else {
            DB::table('modules')->where('id', $moduleId)->update($moduleAttributes);
        }

        $actions = [
            [
                'name' => 'View',
                'slug' => 'patient-promotions.read',
                'description' => 'View the patient promotions catalog and details',
            ],
            [
                'name' => 'Create',
                'slug' => 'patient-promotions.create',
                'description' => 'Create new patient promotions and featured offers',
            ],
            [
                'name' => 'Update',
                'slug' => 'patient-promotions.update',
                'description' => 'Update existing patient promotions and toggle active state',
            ],
            [
                'name' => 'Delete',
                'slug' => 'patient-promotions.delete',
                'description' => 'Delete patient promotions',
            ],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $existingId = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $existingId ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => 'patient-promotions',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('roles') && Schema::hasTable('roles_modules') && Schema::hasTable('roles_modules_permissions')) {
            $roles = DB::table('roles')
                ->whereIn('slug', [Role::SUPERUSER_SLUG])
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

        if (Schema::hasTable('patient_promotions') && DB::table('patient_promotions')->count() === 0) {
            DB::table('patient_promotions')->insert([
                [
                    'title' => 'Chequeo Cardiológico Integral',
                    'description' => 'Consulta + Electrocardiograma',
                    'badge_label' => '20% DCTO',
                    'icon' => 'heart-pulse',
                    'cta_label' => 'Aprovechar oferta',
                    'cta_variant' => 'primary',
                    'appointment_modality' => 'in_person',
                    'terms' => 'Incluye consulta con especialista en cardiología y electrocardiograma en reposo. Aplica previa reserva de cita presencial en sedes habilitadas.',
                    'starts_at' => null,
                    'ends_at' => null,
                    'display_order' => 1,
                    'is_featured' => true,
                    'is_active' => true,
                    'created_by_user_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'title' => 'Perfil de Laboratorio Completo',
                    'description' => 'Hematología, glicemia y perfil lipídico',
                    'badge_label' => '30% DCTO',
                    'icon' => 'flask-conical',
                    'cta_label' => 'Solicitar examen',
                    'cta_variant' => 'outline',
                    'appointment_modality' => 'laboratory',
                    'terms' => 'Requiere ayuno estricto de 8 a 12 horas previo a la toma de muestra. Resultados digitales disponibles en Mis Documentos.',
                    'starts_at' => null,
                    'ends_at' => null,
                    'display_order' => 2,
                    'is_featured' => false,
                    'is_active' => true,
                    'created_by_user_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $moduleId = DB::table('modules')->where('name', 'patient-promotions')->value('id');

        if ($moduleId !== null) {
            if (Schema::hasTable('roles_modules_permissions')) {
                DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('roles_modules')) {
                DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            }

            if (Schema::hasTable('permissions')) {
                DB::table('permissions')->where('module', 'patient-promotions')->delete();
            }

            DB::table('modules')->where('id', $moduleId)->delete();
        }
    }
};
