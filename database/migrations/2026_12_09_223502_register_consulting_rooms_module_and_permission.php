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

        // Seed the 10 initial consulting rooms idempotently
        if (Schema::hasTable('consulting_rooms')) {
            $rooms = [
                ['code' => 'CON-101', 'name' => 'Consultorio 101', 'floor' => 'Planta Baja', 'wing' => 'Ala Norte', 'description' => 'Consultorio de medicina general y triaje ambulatorio.'],
                ['code' => 'CON-102', 'name' => 'Consultorio 102', 'floor' => 'Planta Baja', 'wing' => 'Ala Norte', 'description' => 'Consultorio equipado para cardiología y electrocardiografía.'],
                ['code' => 'CON-103', 'name' => 'Consultorio 103', 'floor' => 'Planta Baja', 'wing' => 'Ala Sur', 'description' => 'Consultorio de pediatría y control de niño sano.'],
                ['code' => 'CON-104', 'name' => 'Consultorio 104', 'floor' => 'Planta Baja', 'wing' => 'Ala Sur', 'description' => 'Consultorio de medicina interna y seguimiento crónico.'],
                ['code' => 'CON-201', 'name' => 'Consultorio 201', 'floor' => 'Piso 1', 'wing' => 'Torre Clínica', 'description' => 'Consultorio de ginecología, obstetricia y ecografía básica.'],
                ['code' => 'CON-202', 'name' => 'Consultorio 202', 'floor' => 'Piso 1', 'wing' => 'Torre Clínica', 'description' => 'Consultorio de dermatología y procedimientos menores.'],
                ['code' => 'CON-203', 'name' => 'Consultorio 203', 'floor' => 'Piso 1', 'wing' => 'Ala Norte', 'description' => 'Consultorio de traumatología y ortopedia.'],
                ['code' => 'CON-204', 'name' => 'Consultorio 204', 'floor' => 'Piso 1', 'wing' => 'Ala Sur', 'description' => 'Consultorio de neurología y evaluación clínica especializada.'],
                ['code' => 'CON-301', 'name' => 'Consultorio 301', 'floor' => 'Piso 2', 'wing' => 'Torre Clínica', 'description' => 'Consultorio de oftalmología y optometría clínica.'],
                ['code' => 'CON-302', 'name' => 'Consultorio 302', 'floor' => 'Piso 2', 'wing' => 'Torre Clínica', 'description' => 'Consultorio multipropósito para interconsultas y especialidades.'],
            ];

            foreach ($rooms as $room) {
                if (! DB::table('consulting_rooms')->where('code', $room['code'])->exists()) {
                    DB::table('consulting_rooms')->insert([
                        ...$room,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (! Schema::hasTable('modules') || ! Schema::hasTable('permissions')) {
            return;
        }

        $moduleId = DB::table('modules')->where('name', 'consulting-rooms')->value('id');

        if ($moduleId === null) {
            $payload = [
                'name' => 'consulting-rooms',
                'display_name' => 'Consultorios',
                'description' => 'Catálogo y administración de consultorios físicos y su disponibilidad para agendas médicas.',
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Schema::hasColumn('modules', 'type')) {
                $payload['type'] = ModuleType::Crud->value;
            }

            $moduleId = DB::table('modules')->insertGetId($payload);
        }

        $actions = [
            ['name' => 'View', 'slug' => 'consulting-rooms.read', 'description' => 'View the Consultorios list and details'],
            ['name' => 'Create', 'slug' => 'consulting-rooms.create', 'description' => 'Create new Consultorios'],
            ['name' => 'Update', 'slug' => 'consulting-rooms.update', 'description' => 'Edit existing Consultorios'],
            ['name' => 'Delete', 'slug' => 'consulting-rooms.delete', 'description' => 'Delete Consultorios'],
        ];

        $permissionIds = [];
        foreach ($actions as $action) {
            $id = DB::table('permissions')->where('slug', $action['slug'])->value('id');
            $permissionIds[] = $id ?? DB::table('permissions')->insertGetId([
                ...$action,
                'module' => 'consulting-rooms',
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
        if (Schema::hasTable('modules')) {
            $moduleId = DB::table('modules')->where('name', 'consulting-rooms')->value('id');

            if ($moduleId !== null) {
                if (Schema::hasTable('roles_modules_permissions')) {
                    DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
                }
                if (Schema::hasTable('roles_modules')) {
                    DB::table('roles_modules')->where('module_id', $moduleId)->delete();
                }
                if (Schema::hasTable('permissions')) {
                    DB::table('permissions')->where('module', 'consulting-rooms')->delete();
                }
                DB::table('modules')->where('id', $moduleId)->delete();
            }
        }
    }
};
