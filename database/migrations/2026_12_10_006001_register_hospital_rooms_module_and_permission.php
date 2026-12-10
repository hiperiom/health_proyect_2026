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

        // 1. Seed 12 representative hospital rooms organized across floors (idempotent)
        $rooms = [
            ['code' => 'OBS-001', 'name' => 'Box Observación 01', 'floor' => 'Planta Baja', 'wing' => 'Emergencia / Observación', 'room_type' => 'observation', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'available', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => true, 'has_private_bathroom' => false, 'has_companion_bed' => false, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 95.00, 'notes' => 'Box equipado para estabilización y observación de corta estancia.'],
            ['code' => 'OBS-002', 'name' => 'Box Observación 02', 'floor' => 'Planta Baja', 'wing' => 'Emergencia / Observación', 'room_type' => 'observation', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'occupied', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => true, 'has_private_bathroom' => false, 'has_companion_bed' => false, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 95.00, 'notes' => 'Acceso directo desde triaje de emergencia adultos.'],

            ['code' => 'HAB-101', 'name' => 'Habitación 101', 'floor' => 'Piso 1', 'wing' => 'Hospitalización General', 'room_type' => 'individual', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'available', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => false, 'has_monitor' => false, 'has_private_bathroom' => true, 'has_companion_bed' => true, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 160.00, 'notes' => 'Habitación privada estándar con cama articulada eléctrica.'],
            ['code' => 'HAB-102', 'name' => 'Habitación 102', 'floor' => 'Piso 1', 'wing' => 'Hospitalización General', 'room_type' => 'semi_private', 'bed_capacity' => 2, 'gender_policy' => 'female', 'occupancy_status' => 'occupied', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => false, 'has_monitor' => false, 'has_private_bathroom' => true, 'has_companion_bed' => false, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 115.00, 'notes' => 'Habitación semiprivada con cortina divisoria antimicrobiana.'],
            ['code' => 'HAB-103', 'name' => 'Habitación 103', 'floor' => 'Piso 1', 'wing' => 'Hospitalización General', 'room_type' => 'semi_private', 'bed_capacity' => 2, 'gender_policy' => 'male', 'occupancy_status' => 'cleaning', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => false, 'has_monitor' => false, 'has_private_bathroom' => true, 'has_companion_bed' => false, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 115.00, 'notes' => 'En proceso de desinfección terminal tras egreso.'],

            ['code' => 'UCI-201', 'name' => 'Box UCI 201', 'floor' => 'Piso 2', 'wing' => 'UCI Adultos', 'room_type' => 'icu', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'occupied', 'isolation_type' => 'contact', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => true, 'has_private_bathroom' => false, 'has_companion_bed' => false, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 420.00, 'notes' => 'Cama crítica con soporte ventilatorio y monitoreo invasivo.'],
            ['code' => 'UCI-202', 'name' => 'Box UCI 202', 'floor' => 'Piso 2', 'wing' => 'UCI Adultos', 'room_type' => 'icu', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'available', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => true, 'has_private_bathroom' => false, 'has_companion_bed' => false, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 420.00, 'notes' => 'Lista para ingreso crítico de guardia.'],
            ['code' => 'AIS-203', 'name' => 'Aislamiento 203', 'floor' => 'Piso 2', 'wing' => 'Aislamiento', 'room_type' => 'isolation', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'available', 'isolation_type' => 'airborne', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => true, 'has_private_bathroom' => true, 'has_companion_bed' => false, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 310.00, 'notes' => 'Habitación con exclusa y presión negativa con filtro HEPA.'],

            ['code' => 'PED-301', 'name' => 'Pediátrica 301', 'floor' => 'Piso 3', 'wing' => 'Pediatría', 'room_type' => 'pediatric', 'bed_capacity' => 1, 'gender_policy' => 'pediatric', 'occupancy_status' => 'available', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => false, 'has_private_bathroom' => true, 'has_companion_bed' => true, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 175.00, 'notes' => 'Cuna clínica / cama pediátrica con sofá cama para representante.'],
            ['code' => 'MAT-302', 'name' => 'Maternidad 302', 'floor' => 'Piso 3', 'wing' => 'Maternidad / Obstetricia', 'room_type' => 'maternity', 'bed_capacity' => 1, 'gender_policy' => 'female', 'occupancy_status' => 'reserved', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => false, 'has_monitor' => false, 'has_private_bathroom' => true, 'has_companion_bed' => true, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 210.00, 'notes' => 'Alojamiento conjunto madre-recién nacido con cuna térmica.'],

            ['code' => 'VIP-401', 'name' => 'Suite VIP 401', 'floor' => 'Piso 4', 'wing' => 'Torre Ejecutiva', 'room_type' => 'vip_suite', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'available', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => true, 'has_private_bathroom' => true, 'has_companion_bed' => true, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 380.00, 'notes' => 'Suite ejecutiva con sala de visitas, frigobar y cama de acompañante.'],
            ['code' => 'VIP-402', 'name' => 'Suite VIP 402', 'floor' => 'Piso 4', 'wing' => 'Torre Ejecutiva', 'room_type' => 'vip_suite', 'bed_capacity' => 1, 'gender_policy' => 'any', 'occupancy_status' => 'maintenance', 'isolation_type' => 'none', 'has_oxygen' => true, 'has_suction' => true, 'has_monitor' => false, 'has_private_bathroom' => true, 'has_companion_bed' => true, 'has_nurse_call' => true, 'has_air_conditioning' => true, 'daily_rate' => 380.00, 'notes' => 'Revisión preventiva de climatización.'],
        ];

        foreach ($rooms as $room) {
            if (! DB::table('hospital_rooms')->where('code', $room['code'])->exists()) {
                DB::table('hospital_rooms')->insert(array_merge($room, [
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        // 2. Register module hospital-rooms (type = crud)
        $module = DB::table('modules')->where('name', 'hospital-rooms')->first();

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId([
                'name' => 'hospital-rooms',
                'display_name' => 'Habitaciones',
                'type' => ModuleType::Crud->value,
                'description' => 'Gestión hospitalaria de habitaciones por pisos, camas, bioseguridad, equipamiento y disponibilidad.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update([
                'display_name' => 'Habitaciones',
                'type' => ModuleType::Crud->value,
                'description' => 'Gestión hospitalaria de habitaciones por pisos, camas, bioseguridad, equipamiento y disponibilidad.',
                'updated_at' => $now,
            ]);
        }

        // 3. Register CRUD permissions
        $permissions = [
            ['name' => 'View', 'slug' => 'hospital-rooms.read', 'description' => 'View hospital rooms by floor and details'],
            ['name' => 'Create', 'slug' => 'hospital-rooms.create', 'description' => 'Register new hospital rooms'],
            ['name' => 'Update', 'slug' => 'hospital-rooms.update', 'description' => 'Edit hospital rooms and occupancy status'],
            ['name' => 'Delete', 'slug' => 'hospital-rooms.delete', 'description' => 'Soft-delete hospital rooms'],
        ];

        $permissionIds = [];
        foreach ($permissions as $perm) {
            $existing = DB::table('permissions')->where('slug', $perm['slug'])->first();
            if ($existing === null) {
                $permissionIds[] = DB::table('permissions')->insertGetId([
                    'name' => $perm['name'],
                    'slug' => $perm['slug'],
                    'module' => 'hospital-rooms',
                    'description' => $perm['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $permissionIds[] = $existing->id;
            }
        }

        // 4. Assign module and permissions to superusuario and administrador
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

            foreach ($permissionIds as $permId) {
                $exists = DB::table('roles_modules_permissions')
                    ->where('role_id', $role->id)
                    ->where('module_id', $moduleId)
                    ->where('permission_id', $permId)
                    ->exists();

                if (! $exists) {
                    DB::table('roles_modules_permissions')->insert([
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'permission_id' => $permId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        $module = DB::table('modules')->where('name', 'hospital-rooms')->first();
        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        DB::table('permissions')->where('module', 'hospital-rooms')->delete();
    }
};
