<?php

declare(strict_types=1);

use App\Enums\ModuleType;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('staff_attendance_enrollment_tokens')) {
            Schema::create('staff_attendance_enrollment_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('issued_by_user_id')->constrained('users')->cascadeOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->string('otp_hash', 255);
                $table->string('staff_role_slug', 40);
                $table->string('service_area', 120)->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->unsignedSmallInteger('max_attempts')->default(5);
                $table->timestamps();

                $table->index(['user_id', 'expires_at'], 'att_enroll_user_exp_idx');
            });
        }

        if (! Schema::hasTable('staff_attendance_devices')) {
            Schema::create('staff_attendance_devices', function (Blueprint $table): void {
                $table->id();
                $table->uuid('device_uuid')->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('device_label', 120);
                $table->text('public_key_pem');
                $table->string('public_key_fingerprint', 64)->unique();
                $table->string('key_algorithm', 32)->default('ECDSA-P256-SHA256');
                $table->string('staff_role_slug', 40);
                $table->string('service_area', 120)->nullable();
                $table->string('pin_hash', 255);
                $table->unsignedSmallInteger('pin_failed_attempts')->default(0);
                $table->timestamp('pin_locked_until')->nullable();
                $table->string('status', 20)->default('active')->index();
                $table->timestamp('enrolled_at');
                $table->timestamp('last_used_at')->nullable();
                $table->string('last_seen_ip', 45)->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->foreignId('revoked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('revocation_reason', 255)->nullable();
                $table->timestamps();

                $table->index(['user_id', 'status'], 'att_devices_user_status_idx');
            });
        }

        if (! Schema::hasTable('staff_attendance_challenges')) {
            Schema::create('staff_attendance_challenges', function (Blueprint $table): void {
                $table->id();
                $table->uuid('challenge_uuid')->unique();
                $table->string('nonce', 96)->unique();
                $table->string('totem_code', 60);
                $table->string('service_area', 120);
                $table->foreignId('health_center_id')->nullable()->constrained('health_centers')->nullOnDelete();
                $table->foreignId('ambulatory_id')->nullable()->constrained('ambulatories')->nullOnDelete();
                $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('issued_at');
                $table->timestamp('expires_at')->index();
                $table->timestamp('consumed_at')->nullable();
                $table->foreignId('consumed_by_device_id')->nullable()->constrained('staff_attendance_devices')->nullOnDelete();
                $table->string('issued_ip', 45)->nullable();
                $table->timestamps();

                $table->index(['totem_code', 'expires_at'], 'att_challenges_totem_exp_idx');
            });
        }

        if (! Schema::hasTable('staff_attendance_logs')) {
            Schema::create('staff_attendance_logs', function (Blueprint $table): void {
                $table->id();
                $table->uuid('event_uuid')->unique();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('device_id')->nullable()->constrained('staff_attendance_devices')->nullOnDelete();
                $table->foreignId('challenge_id')->nullable()->constrained('staff_attendance_challenges')->nullOnDelete();
                $table->foreignId('staff_shift_id')->nullable()->constrained('staff_shifts')->nullOnDelete();
                $table->string('staff_role_slug', 40);
                $table->string('service_area', 120)->nullable();
                $table->string('event_type', 32)->index();
                $table->string('previous_state', 24);
                $table->string('new_state', 24);
                $table->boolean('signature_verified')->default(false);
                $table->boolean('pin_verified')->default(false);
                $table->boolean('is_coverage_shift')->default(false);
                $table->timestamp('server_occurred_at')->index();
                $table->timestamp('client_reported_at')->nullable();
                $table->string('server_ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->string('totem_code', 60)->nullable();
                $table->foreignId('reference_log_id')->nullable()->constrained('staff_attendance_logs')->restrictOnDelete();
                $table->string('payload_hash', 64);
                $table->string('previous_hash', 64)->nullable();
                $table->text('notes')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['user_id', 'server_occurred_at'], 'att_logs_user_occ_idx');
                $table->index(['user_id', 'event_type', 'id'], 'att_logs_user_evt_id_idx');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION prevent_staff_attendance_logs_mutation()
                RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'staff_attendance_logs is append-only; UPDATE and DELETE are forbidden';
                END;
                $$ LANGUAGE plpgsql;

                DROP TRIGGER IF EXISTS trg_staff_attendance_logs_immutable ON staff_attendance_logs;
                CREATE TRIGGER trg_staff_attendance_logs_immutable
                BEFORE UPDATE OR DELETE ON staff_attendance_logs
                FOR EACH ROW
                EXECUTE FUNCTION prevent_staff_attendance_logs_mutation();
            SQL);
        }

        if (! Schema::hasTable('staff_attendance_discrepancy_alerts')) {
            Schema::create('staff_attendance_discrepancy_alerts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('attendance_log_id')->constrained('staff_attendance_logs')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('staff_shift_id')->nullable()->constrained('staff_shifts')->nullOnDelete();
                $table->string('staff_role_slug', 40);
                $table->string('service_area', 120)->nullable();
                $table->string('alert_type', 50);
                $table->string('severity', 20)->default('warning');
                $table->string('status', 20)->default('open')->index();
                $table->string('summary', 255);
                $table->json('details')->nullable();
                $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->timestamps();

                $table->index(['status', 'severity'], 'att_alerts_status_sev_idx');
            });
        }

        $this->registerModuleAndPermissions();
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_staff_attendance_logs_immutable ON staff_attendance_logs;');
            DB::unprepared('DROP FUNCTION IF EXISTS prevent_staff_attendance_logs_mutation();');
        }

        $module = DB::table('modules')->where('name', 'staff-attendance')->first();

        if ($module !== null) {
            DB::table('roles_modules_permissions')->where('module_id', $module->id)->delete();
            DB::table('roles_modules')->where('module_id', $module->id)->delete();
            DB::table('permissions')->where('module', 'staff-attendance')->delete();
            DB::table('modules')->where('id', $module->id)->delete();
        }

        Schema::dropIfExists('staff_attendance_discrepancy_alerts');
        Schema::dropIfExists('staff_attendance_logs');
        Schema::dropIfExists('staff_attendance_challenges');
        Schema::dropIfExists('staff_attendance_devices');
        Schema::dropIfExists('staff_attendance_enrollment_tokens');
    }

    private function registerModuleAndPermissions(): void
    {
        $now = now();
        $module = DB::table('modules')->where('name', 'staff-attendance')->first();

        $attributes = [
            'display_name' => 'Control de Asistencia',
            'type' => ModuleType::Crud->value,
            'description' => 'Control criptográfico de acceso y asistencia laboral PWA con enrolamiento de dispositivos, tótem QR efímero, PIN, bitácora inmutable y alertas clínicas.',
            'updated_at' => $now,
        ];

        if ($module === null) {
            $moduleId = DB::table('modules')->insertGetId(array_merge($attributes, [
                'name' => 'staff-attendance',
                'created_at' => $now,
            ]));
        } else {
            $moduleId = $module->id;
            DB::table('modules')->where('id', $moduleId)->update($attributes);
        }

        $permissionDefinitions = [
            'staff-attendance.read' => [
                'name' => 'View',
                'description' => 'Access the staff attendance PWA clock, dynamic QR totem and audit views',
                'roles' => [Role::SUPERUSER_SLUG, 'administrador', 'doctor', 'enfermeria', 'asistencial'],
            ],
            'staff-attendance.manage' => [
                'name' => 'Manage',
                'description' => 'Issue enrollment tokens, revoke devices, append audit corrections and review discrepancy alerts',
                'roles' => [Role::SUPERUSER_SLUG, 'administrador'],
            ],
        ];

        foreach ($permissionDefinitions as $slug => $meta) {
            $permission = DB::table('permissions')->where('slug', $slug)->first();

            if ($permission === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'name' => $meta['name'],
                    'slug' => $slug,
                    'module' => 'staff-attendance',
                    'description' => $meta['description'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $permissionId = $permission->id;
            }

            $roles = DB::table('roles')->whereIn('slug', $meta['roles'])->get(['id']);

            foreach ($roles as $role) {
                if (! DB::table('roles_modules')->where('role_id', $role->id)->where('module_id', $moduleId)->exists()) {
                    DB::table('roles_modules')->insert([
                        'role_id' => $role->id,
                        'module_id' => $moduleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                if (! DB::table('roles_modules_permissions')
                    ->where('role_id', $role->id)
                    ->where('module_id', $moduleId)
                    ->where('permission_id', $permissionId)
                    ->exists()
                ) {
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
};
