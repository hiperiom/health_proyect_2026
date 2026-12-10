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
        if (! Schema::hasTable('appointment_bookings')) {
            Schema::create('appointment_bookings', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40)->unique();
                $table->foreignId('patient_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('outpatient_center', 160);
                $table->string('outpatient_location', 160)->nullable();
                $table->foreignId('medical_specialty_id')->nullable()->constrained('medical_specialties')->nullOnDelete();
                $table->string('specialty_name', 140);
                $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->string('doctor_name', 160);
                $table->string('doctor_specialty_label', 140)->nullable();
                $table->date('appointment_date');
                $table->string('appointment_time', 10);
                $table->string('consultation_reason', 255);
                $table->json('lab_exams')->nullable();
                $table->string('status', 30)->default('confirmed');
                $table->timestamps();
                $table->softDeletes();

                $table->index(['patient_user_id', 'appointment_date']);
                $table->index(['appointment_date', 'status']);
            });
        }

        $now = now();

        DB::table('modules')->updateOrInsert(
            ['name' => 'new-appointment'],
            [
                'display_name' => 'Nueva Cita',
                'type' => ModuleType::Registration->value,
                'description' => 'Asistente paso a paso para agendar una nueva cita médica por ambulatorio, especialidad, médico, horario, motivo y exámenes previos.',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $moduleId = DB::table('modules')->where('name', 'new-appointment')->value('id');

        if (! $moduleId) {
            return;
        }

        $permissions = [
            [
                'name' => 'View',
                'slug' => 'new-appointment.read',
                'module' => 'new-appointment',
                'description' => 'Access the Nueva Cita appointment scheduling wizard',
            ],
            [
                'name' => 'Create',
                'slug' => 'new-appointment.create',
                'module' => 'new-appointment',
                'description' => 'Register and confirm new medical appointments with attached lab exams',
            ],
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

        $roleSlugs = ['superusuario', 'administrador', 'doctor', 'paciente', 'personal-asistencial'];
        $roles = DB::table('roles')->whereIn('slug', $roleSlugs)->get(['id', 'slug']);

        foreach ($roles as $role) {
            DB::table('roles_modules')->updateOrInsert(
                ['role_id' => $role->id, 'module_id' => $moduleId],
                ['created_at' => $now, 'updated_at' => $now]
            );

            foreach ($permissionIds as $permissionId) {
                DB::table('roles_modules_permissions')->updateOrInsert(
                    [
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'permission_id' => $permissionId,
                    ],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }

    public function down(): void
    {
        $moduleId = DB::table('modules')->where('name', 'new-appointment')->value('id');

        if ($moduleId) {
            DB::table('roles_modules_permissions')->where('module_id', $moduleId)->delete();
            DB::table('roles_modules')->where('module_id', $moduleId)->delete();
            DB::table('permissions')->where('module', 'new-appointment')->delete();
            DB::table('modules')->where('id', $moduleId)->delete();
        }

        Schema::dropIfExists('appointment_bookings');
    }
};
