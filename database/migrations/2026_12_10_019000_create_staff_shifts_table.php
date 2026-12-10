<?php

use App\Enums\ModuleType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_shifts')) {
            Schema::create('staff_shifts', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->date('shift_date');
                $table->string('shift_type', 20)->default('morning'); // morning, afternoon, night, 24h
                $table->string('start_time', 10)->default('07:00');
                $table->string('end_time', 10)->default('15:00');
                $table->string('service_area', 120);
                $table->foreignId('staff_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('staff_name', 160);
                $table->string('staff_category', 30)->default('nurse'); // doctor, nurse, assistance
                $table->string('role_label', 120)->nullable();
                $table->json('assigned_beds')->nullable();
                $table->string('status', 30)->default('scheduled'); // scheduled, active, handover, completed, absent
                $table->boolean('is_on_call')->default(false);
                $table->text('handover_notes')->nullable();
                $table->foreignId('handed_over_to_shift_id')->nullable()->constrained('staff_shifts')->nullOnDelete();
                $table->timestamp('handover_at')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['shift_date', 'shift_type']);
                $table->index(['staff_category', 'status']);
                $table->index(['service_area', 'shift_date']);
            });
        }

        $now = now();
        $today = $now->toDateString();

        // Register module: Guardias Asistenciales (staff-shifts)
        DB::table('modules')->updateOrInsert(
            ['name' => 'staff-shifts'],
            [
                'display_name' => 'Guardias Asistenciales',
                'type' => ModuleType::Crud->value,
                'description' => 'Gestión y planificación de guardias del personal médico, de enfermería y asistencial con relevo SBAR concatenado al control de enfermería.',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $moduleId = DB::table('modules')->where('name', 'staff-shifts')->value('id');

        if ($moduleId) {
            $permissions = [
                ['name' => 'View', 'slug' => 'staff-shifts.read', 'module' => 'staff-shifts', 'description' => 'View medical, nursing, and assistance staff shifts'],
                ['name' => 'Create', 'slug' => 'staff-shifts.create', 'module' => 'staff-shifts', 'description' => 'Schedule new staff shifts'],
                ['name' => 'Update', 'slug' => 'staff-shifts.update', 'module' => 'staff-shifts', 'description' => 'Update shifts, status transitions, and SBAR handovers'],
                ['name' => 'Delete', 'slug' => 'staff-shifts.delete', 'module' => 'staff-shifts', 'description' => 'Cancel or delete staff shifts'],
            ];

            $permissionIds = [];
            foreach ($permissions as $permission) {
                DB::table('permissions')->updateOrInsert(
                    ['slug' => $permission['slug']],
                    [
                        'name' => $permission['name'],
                        'module' => $permission['module'],
                        'description' => $permission['description'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );

                $permId = DB::table('permissions')->where('slug', $permission['slug'])->value('id');
                if ($permId) {
                    $permissionIds[$permission['slug']] = $permId;
                }
            }

            $roleMatrix = [
                'superusuario' => ['staff-shifts.read', 'staff-shifts.create', 'staff-shifts.update', 'staff-shifts.delete'],
                'administrador' => ['staff-shifts.read', 'staff-shifts.create', 'staff-shifts.update', 'staff-shifts.delete'],
                'doctor' => ['staff-shifts.read', 'staff-shifts.update'],
                'enfermeria' => ['staff-shifts.read', 'staff-shifts.create', 'staff-shifts.update'],
                'personal-asistencial' => ['staff-shifts.read', 'staff-shifts.create', 'staff-shifts.update'],
            ];

            $roles = DB::table('roles')->whereIn('slug', array_keys($roleMatrix))->get(['id', 'slug']);
            foreach ($roles as $role) {
                DB::table('roles_modules')->updateOrInsert(
                    ['role_id' => $role->id, 'module_id' => $moduleId],
                    ['created_at' => $now, 'updated_at' => $now]
                );

                foreach ($roleMatrix[$role->slug] ?? [] as $slug) {
                    if (! isset($permissionIds[$slug])) {
                        continue;
                    }

                    DB::table('roles_modules_permissions')->updateOrInsert(
                        [
                            'role_id' => $role->id,
                            'module_id' => $moduleId,
                            'permission_id' => $permissionIds[$slug],
                        ],
                        ['created_at' => $now, 'updated_at' => $now]
                    );
                }
            }
        }

        // Seed realistic interconnected shifts for today if table is empty
        if (DB::table('staff_shifts')->count() === 0) {
            $doctorUserId = DB::table('users')->where('email', 'doctor@test.com')->value('id');

            $afternoonNurseShiftId = DB::table('staff_shifts')->insertGetId([
                'code' => 'GRD-2026-002',
                'shift_date' => $today,
                'shift_type' => 'afternoon',
                'start_time' => '15:00',
                'end_time' => '23:00',
                'service_area' => 'Hospitalización Piso 2',
                'staff_user_id' => null,
                'staff_name' => 'Enf. Valeria Mendoza',
                'staff_category' => 'nurse',
                'role_label' => 'Enfermera Jefe de Turno Tarde',
                'assigned_beds' => json_encode(['Cama 202', 'Cama 203', 'Cama 205', 'Cama 210']),
                'status' => 'scheduled',
                'is_on_call' => false,
                'handover_notes' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('staff_shifts')->insert([
                [
                    'code' => 'GRD-2026-001',
                    'shift_date' => $today,
                    'shift_type' => 'morning',
                    'start_time' => '07:00',
                    'end_time' => '15:00',
                    'service_area' => 'Hospitalización Piso 2',
                    'staff_user_id' => null,
                    'staff_name' => 'Enf. Sara García',
                    'staff_category' => 'nurse',
                    'role_label' => 'Enfermera Especialista en Cuidados',
                    'assigned_beds' => json_encode(['Cama 202', 'Cama 203', 'Cama 205', 'Cama 210']),
                    'status' => 'active',
                    'is_on_call' => false,
                    'handover_notes' => 'Paciente Cama 203 requiere vigilancia de vía IV y signos vitales; Cama 205 con glucemia 180 mg/dL notificada a medicina interna.',
                    'handed_over_to_shift_id' => $afternoonNurseShiftId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'GRD-2026-003',
                    'shift_date' => $today,
                    'shift_type' => 'morning',
                    'start_time' => '07:00',
                    'end_time' => '15:00',
                    'service_area' => 'Hospitalización Piso 2',
                    'staff_user_id' => $doctorUserId,
                    'staff_name' => 'Dr. Alex Chen',
                    'staff_category' => 'doctor',
                    'role_label' => 'Médico Internista de Guardia',
                    'assigned_beds' => json_encode(['Cama 202', 'Cama 203', 'Cama 205', 'Cama 210']),
                    'status' => 'active',
                    'is_on_call' => true,
                    'handover_notes' => 'Disponible para interconsulta por hiperglucemia Cama 205 y ajuste de hidratación Cama 203.',
                    'handed_over_to_shift_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'GRD-2026-004',
                    'shift_date' => $today,
                    'shift_type' => 'morning',
                    'start_time' => '07:00',
                    'end_time' => '15:00',
                    'service_area' => 'Hospitalización Piso 2',
                    'staff_user_id' => null,
                    'staff_name' => 'Téc. Marcos Delgado',
                    'staff_category' => 'assistance',
                    'role_label' => 'Auxiliar de Logística y Farmacia',
                    'assigned_beds' => json_encode(['Carro A', 'Carro B']),
                    'status' => 'active',
                    'is_on_call' => false,
                    'handover_notes' => 'Encargado de reposición de Carro A y Carro B desde almacén central.',
                    'handed_over_to_shift_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'GRD-2026-005',
                    'shift_date' => $today,
                    'shift_type' => 'night',
                    'start_time' => '23:00',
                    'end_time' => '07:00',
                    'service_area' => 'Hospitalización Piso 2',
                    'staff_user_id' => null,
                    'staff_name' => 'Enf. Diego Paredes',
                    'staff_category' => 'nurse',
                    'role_label' => 'Enfermero Turno Nocturno',
                    'assigned_beds' => json_encode(['Cama 202', 'Cama 203', 'Cama 205', 'Cama 210']),
                    'status' => 'scheduled',
                    'is_on_call' => false,
                    'handover_notes' => null,
                    'handed_over_to_shift_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'code' => 'GRD-2026-006',
                    'shift_date' => $today,
                    'shift_type' => '24h',
                    'start_time' => '08:00',
                    'end_time' => '08:00',
                    'service_area' => 'UCI Adultos',
                    'staff_user_id' => null,
                    'staff_name' => 'Dra. Sofía Ramírez',
                    'staff_category' => 'doctor',
                    'role_label' => 'Intensivista de Guardia 24h',
                    'assigned_beds' => json_encode(['UCI-01', 'UCI-02', 'UCI-03']),
                    'status' => 'active',
                    'is_on_call' => true,
                    'handover_notes' => 'Guardia de 24h con soporte de retén para traslados desde Piso 2.',
                    'handed_over_to_shift_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        $moduleId = DB::table('modules')->where('name', 'staff-shifts')->value('id');
        if ($moduleId) {
            DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            DB::table('permissions')->where('module', 'staff-shifts')->delete();
            DB::table('modules')->where('id', $moduleId)->delete();
        }

        Schema::dropIfExists('staff_shifts');
    }
};
