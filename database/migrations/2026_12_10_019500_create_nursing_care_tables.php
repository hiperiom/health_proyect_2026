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
        if (! Schema::hasTable('nursing_care_records')) {
            Schema::create('nursing_care_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_shift_id')->constrained('staff_shifts')->cascadeOnDelete();
                $table->string('round_time', 10)->default('08:00');
                $table->string('patient_name', 160);
                $table->string('bed_code', 40);
                $table->string('patient_initials', 6)->default('PX');
                $table->string('acuity_level', 20)->default('stable'); // stable, observation, critical
                $table->json('care_tasks')->nullable(); // [{id, label, completed, completed_at}]
                $table->json('vitals')->nullable(); // {bp, hr, temp, spo2, glucose, ketones, insulin, updated_at}
                $table->json('medication_log')->nullable(); // [{id, drug, dose, route, administered_at, by}]
                $table->json('evolution_notes')->nullable(); // [{id, note, created_at, author}]
                $table->boolean('is_critical')->default(false);
                $table->string('status', 30)->default('in_progress'); // pending, in_progress, completed
                $table->timestamps();
                $table->softDeletes();

                $table->index(['staff_shift_id', 'round_time']);
                $table->index(['is_critical', 'status']);
            });
        }

        if (! Schema::hasTable('nursing_alerts')) {
            Schema::create('nursing_alerts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('staff_shift_id')->constrained('staff_shifts')->cascadeOnDelete();
                $table->foreignId('nursing_care_record_id')->nullable()->constrained('nursing_care_records')->nullOnDelete();
                $table->string('bed_or_scope', 80);
                $table->string('title', 180);
                $table->string('severity', 20)->default('pending'); // alert, pending
                $table->string('action_label', 60)->default('Revisar ahora');
                $table->string('action_type', 30)->default('review'); // review, notify_doctor, confirm_med, handover
                $table->string('status', 20)->default('open'); // open, resolved
                $table->string('resolution_note', 255)->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();

                $table->index(['staff_shift_id', 'status']);
            });
        }

        if (! Schema::hasTable('nursing_inventory_items')) {
            Schema::create('nursing_inventory_items', function (Blueprint $table) {
                $table->id();
                $table->string('cart_name', 60)->default('Carro A'); // Carro A, Carro B
                $table->string('item_name', 140);
                $table->string('unit', 40)->default('unidades');
                $table->unsignedInteger('quantity')->default(10);
                $table->unsignedInteger('min_threshold')->default(5);
                $table->string('restock_status', 30)->default('ok'); // ok, requested, waiting
                $table->string('requested_by', 140)->nullable();
                $table->timestamp('requested_at')->nullable();
                $table->timestamps();

                $table->index(['cart_name', 'restock_status']);
            });
        }

        $now = now();

        // Register module: Control de Enfermería (nursing-care)
        DB::table('modules')->updateOrInsert(
            ['name' => 'nursing-care'],
            [
                'display_name' => 'Control de Enfermería',
                'type' => ModuleType::Crud->value,
                'description' => 'Panel de cuidados de enfermería por guardia con rondas cronológicas, monitoreo de camas críticas, alertas, medicación, evolución e inventario de carro.',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $moduleId = DB::table('modules')->where('name', 'nursing-care')->value('id');

        if ($moduleId) {
            $permissions = [
                ['name' => 'View', 'slug' => 'nursing-care.read', 'module' => 'nursing-care', 'description' => 'View the Control de Enfermería dashboard and care rounds'],
                ['name' => 'Create', 'slug' => 'nursing-care.create', 'module' => 'nursing-care', 'description' => 'Create care rounds, log vitals, medication, evolution notes, and restock requests'],
                ['name' => 'Update', 'slug' => 'nursing-care.update', 'module' => 'nursing-care', 'description' => 'Toggle care tasks, resolve alerts, and update patient monitoring'],
                ['name' => 'Delete', 'slug' => 'nursing-care.delete', 'module' => 'nursing-care', 'description' => 'Delete nursing care round entries'],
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
                'superusuario' => ['nursing-care.read', 'nursing-care.create', 'nursing-care.update', 'nursing-care.delete'],
                'administrador' => ['nursing-care.read', 'nursing-care.create', 'nursing-care.update', 'nursing-care.delete'],
                'enfermeria' => ['nursing-care.read', 'nursing-care.create', 'nursing-care.update', 'nursing-care.delete'],
                'doctor' => ['nursing-care.read', 'nursing-care.update'],
                'personal-asistencial' => ['nursing-care.read', 'nursing-care.create'],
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

        // Seed care rounds, alerts, and cart inventory linked to Enf. Sara García's morning shift
        $morningShiftId = DB::table('staff_shifts')->where('code', 'GRD-2026-001')->value('id')
            ?? DB::table('staff_shifts')->orderBy('id')->value('id');

        if ($morningShiftId && DB::table('nursing_care_records')->count() === 0) {
            $cama202Id = DB::table('nursing_care_records')->insertGetId([
                'staff_shift_id' => $morningShiftId,
                'round_time' => '08:00',
                'patient_name' => 'Elena Morales',
                'bed_code' => 'Cama 202',
                'patient_initials' => 'EM',
                'acuity_level' => 'stable',
                'care_tasks' => json_encode([
                    ['id' => 't-202-1', 'label' => 'Constantes vitales', 'completed' => true, 'completed_at' => '08:15 AM'],
                    ['id' => 't-202-2', 'label' => 'Curar Herida', 'completed' => true, 'completed_at' => '08:30 AM'],
                    ['id' => 't-202-3', 'label' => 'Cambio de posición', 'completed' => false, 'completed_at' => null],
                ]),
                'vitals' => json_encode([
                    'bp' => '118/76',
                    'hr' => 74,
                    'temp' => 36.6,
                    'spo2' => 98,
                    'glucose' => 102,
                    'ketones' => 'Neg',
                    'insulin' => 'No aplica',
                    'updated_at' => '08:15 AM',
                ]),
                'medication_log' => json_encode([
                    ['id' => 'med-1', 'drug' => 'Paracetamol 1 g', 'dose' => '1 vial', 'route' => 'IV', 'administered_at' => '08:05 AM', 'by' => 'Enf. Sara García'],
                ]),
                'evolution_notes' => json_encode([
                    ['id' => 'ev-1', 'note' => 'Paciente orientada, herida quirúrgica limpia sin signos de flogosis. Tolera vía oral.', 'created_at' => '08:35 AM', 'author' => 'Enf. Sara García'],
                ]),
                'is_critical' => false,
                'status' => 'in_progress',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $cama203Id = DB::table('nursing_care_records')->insertGetId([
                'staff_shift_id' => $morningShiftId,
                'round_time' => '10:00',
                'patient_name' => 'Roberto Ruiz',
                'bed_code' => 'Cama 203',
                'patient_initials' => 'RR',
                'acuity_level' => 'critical',
                'care_tasks' => json_encode([
                    ['id' => 't-203-1', 'label' => 'Administrar Medicación', 'completed' => true, 'completed_at' => '10:05 AM'],
                    ['id' => 't-203-2', 'label' => 'Revisar IV', 'completed' => false, 'completed_at' => null],
                    ['id' => 't-203-3', 'label' => 'Apoyo nutricional', 'completed' => false, 'completed_at' => null],
                ]),
                'vitals' => json_encode([
                    'bp' => '140/90',
                    'hr' => 110,
                    'temp' => 37.8,
                    'spo2' => 95,
                    'glucose' => 118,
                    'ketones' => 'Neg',
                    'insulin' => 'No aplica',
                    'updated_at' => '09:50 AM',
                ]),
                'medication_log' => json_encode([
                    ['id' => 'med-2', 'drug' => 'Suero Fisiológico 0.9%', 'dose' => '500 mL', 'route' => 'IV', 'administered_at' => '08:00 AM', 'by' => 'Enf. Sara García'],
                ]),
                'evolution_notes' => json_encode([
                    ['id' => 'ev-2', 'note' => 'Presenta taquicardia leve (110 lpm) y febrícula 37.8 °C. Se detecta resistencia en vía periférica derecha.', 'created_at' => '09:52 AM', 'author' => 'Enf. Sara García'],
                ]),
                'is_critical' => true,
                'status' => 'in_progress',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $cama205Id = DB::table('nursing_care_records')->insertGetId([
                'staff_shift_id' => $morningShiftId,
                'round_time' => '10:00',
                'patient_name' => 'Carmen López',
                'bed_code' => 'Cama 205',
                'patient_initials' => 'CL',
                'acuity_level' => 'critical',
                'care_tasks' => json_encode([
                    ['id' => 't-205-1', 'label' => 'Higiene parcial', 'completed' => true, 'completed_at' => '09:40 AM'],
                    ['id' => 't-205-2', 'label' => 'Balance hídrico', 'completed' => false, 'completed_at' => null],
                    ['id' => 't-205-3', 'label' => 'Control Glucemia', 'completed' => true, 'completed_at' => '10:00 AM'],
                ]),
                'vitals' => json_encode([
                    'bp' => '128/80',
                    'hr' => 84,
                    'temp' => 36.8,
                    'spo2' => 97,
                    'glucose' => 180,
                    'ketones' => 'Neg',
                    'insulin' => 'Ok',
                    'updated_at' => '10:00 AM',
                ]),
                'medication_log' => json_encode([
                    ['id' => 'med-3', 'drug' => 'Insulina Rápida', 'dose' => '6 UI', 'route' => 'SC', 'administered_at' => '07:45 AM', 'by' => 'Enf. Sara García'],
                ]),
                'evolution_notes' => json_encode([
                    ['id' => 'ev-3', 'note' => 'Glucemia capilar 180 mg/dL, cetonas negativas, esquema de insulina al día. Pendiente reevaluación médica.', 'created_at' => '10:04 AM', 'author' => 'Enf. Sara García'],
                ]),
                'is_critical' => true,
                'status' => 'in_progress',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('nursing_care_records')->insert([
                'staff_shift_id' => $morningShiftId,
                'round_time' => '12:00',
                'patient_name' => 'Andrés Vargas',
                'bed_code' => 'Cama 210',
                'patient_initials' => 'AV',
                'acuity_level' => 'observation',
                'care_tasks' => json_encode([
                    ['id' => 't-210-1', 'label' => 'Constantes vitales', 'completed' => false, 'completed_at' => null],
                    ['id' => 't-210-2', 'label' => 'Medicamento PRN', 'completed' => false, 'completed_at' => null],
                    ['id' => 't-210-3', 'label' => 'Educación Paciente', 'completed' => false, 'completed_at' => null],
                ]),
                'vitals' => json_encode([
                    'bp' => '122/78',
                    'hr' => 76,
                    'temp' => 36.5,
                    'spo2' => 99,
                    'glucose' => 96,
                    'ketones' => 'Neg',
                    'insulin' => 'No aplica',
                    'updated_at' => '08:00 AM',
                ]),
                'medication_log' => json_encode([]),
                'evolution_notes' => json_encode([
                    ['id' => 'ev-4', 'note' => 'Evolución favorable, sin dolor. Plan de educación de egreso programado al mediodía.', 'created_at' => '08:20 AM', 'author' => 'Enf. Sara García'],
                ]),
                'is_critical' => false,
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('nursing_alerts')->insert([
                [
                    'staff_shift_id' => $morningShiftId,
                    'nursing_care_record_id' => $cama203Id,
                    'bed_or_scope' => 'Cama 203',
                    'title' => 'Vía IV obstruida',
                    'severity' => 'alert',
                    'action_label' => 'Revisar ahora',
                    'action_type' => 'review',
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'staff_shift_id' => $morningShiftId,
                    'nursing_care_record_id' => $cama205Id,
                    'bed_or_scope' => 'Cama 205',
                    'title' => 'Glucemia Alta (180 mg/dL)',
                    'severity' => 'alert',
                    'action_label' => 'Informar Médico',
                    'action_type' => 'notify_doctor',
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'staff_shift_id' => $morningShiftId,
                    'nursing_care_record_id' => $cama202Id,
                    'bed_or_scope' => 'Cama 202',
                    'title' => 'Medicamento 10:00 AM',
                    'severity' => 'pending',
                    'action_label' => 'Confirmar',
                    'action_type' => 'confirm_med',
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'staff_shift_id' => $morningShiftId,
                    'nursing_care_record_id' => null,
                    'bed_or_scope' => 'Turno Siguiente',
                    'title' => 'Preparar Transferencia',
                    'severity' => 'pending',
                    'action_label' => 'Iniciar',
                    'action_type' => 'handover',
                    'status' => 'open',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }

        if (DB::table('nursing_inventory_items')->count() === 0) {
            DB::table('nursing_inventory_items')->insert([
                ['cart_name' => 'Carro A', 'item_name' => 'Paracetamol 1 g IV', 'unit' => 'viales', 'quantity' => 14, 'min_threshold' => 6, 'restock_status' => 'ok', 'requested_by' => null, 'requested_at' => null, 'created_at' => $now, 'updated_at' => $now],
                ['cart_name' => 'Carro A', 'item_name' => 'Insulina Rápida 100 UI/mL', 'unit' => 'frascos', 'quantity' => 3, 'min_threshold' => 5, 'restock_status' => 'requested', 'requested_by' => 'Enf. Sara García', 'requested_at' => $now, 'created_at' => $now, 'updated_at' => $now],
                ['cart_name' => 'Carro B', 'item_name' => 'Suero Fisiológico 0.9% 500 mL', 'unit' => 'bolsas', 'quantity' => 18, 'min_threshold' => 8, 'restock_status' => 'ok', 'requested_by' => null, 'requested_at' => null, 'created_at' => $now, 'updated_at' => $now],
                ['cart_name' => 'Carro B', 'item_name' => 'Metformina 850 mg', 'unit' => 'blísteres', 'quantity' => 9, 'min_threshold' => 5, 'restock_status' => 'ok', 'requested_by' => null, 'requested_at' => null, 'created_at' => $now, 'updated_at' => $now],
                ['cart_name' => 'Carro B', 'item_name' => 'Aspirina 100 mg', 'unit' => 'blísteres', 'quantity' => 4, 'min_threshold' => 6, 'restock_status' => 'waiting', 'requested_by' => 'Enf. Sara García', 'requested_at' => $now, 'created_at' => $now, 'updated_at' => $now],
                ['cart_name' => 'Carro A', 'item_name' => 'Catéter IV 20G + Apósito estéril', 'unit' => 'kits', 'quantity' => 12, 'min_threshold' => 6, 'restock_status' => 'ok', 'requested_by' => null, 'requested_at' => null, 'created_at' => $now, 'updated_at' => $now],
            ]);
        }
    }

    public function down(): void
    {
        $moduleId = DB::table('modules')->where('name', 'nursing-care')->value('id');
        if ($moduleId) {
            DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            DB::table('permissions')->where('module', 'nursing-care')->delete();
            DB::table('modules')->where('id', $moduleId)->delete();
        }

        Schema::dropIfExists('nursing_inventory_items');
        Schema::dropIfExists('nursing_alerts');
        Schema::dropIfExists('nursing_care_records');
    }
};
