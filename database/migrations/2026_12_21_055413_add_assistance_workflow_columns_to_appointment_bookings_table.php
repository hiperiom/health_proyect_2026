<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->timestamp('checked_in_at')->nullable()->after('confirmed_by_user_id');
            $table->foreignId('checked_in_by_user_id')
                ->nullable()
                ->after('checked_in_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('rescheduled_at')->nullable()->after('expired_at');
            $table->foreignId('rescheduled_by_user_id')
                ->nullable()
                ->after('rescheduled_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->unsignedSmallInteger('arrival_order')->nullable()->after('queue_number');
            $table->string('arrival_order_slot_hour', 2)->nullable()->after('arrival_order');
            $table->string('insurance_provider', 120)->nullable()->after('consultation_reason');
            $table->string('insurance_approval_code', 80)->nullable()->after('insurance_provider');

            $table->index(
                ['appointment_date', 'doctor_id', 'arrival_order_slot_hour'],
                'appt_bookings_date_doc_hour_idx'
            );
        });

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement(
                "CREATE UNIQUE INDEX appt_bookings_doctor_date_hour_arrival_order_unique
                ON appointment_bookings (doctor_id, appointment_date, arrival_order_slot_hour, arrival_order)
                WHERE doctor_id IS NOT NULL
                    AND arrival_order_slot_hour IS NOT NULL
                    AND arrival_order IS NOT NULL
                    AND status NOT IN ('cancelled', 'expired')
                    AND deleted_at IS NULL"
            );
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement(
                "ALTER TABLE appointment_bookings
                ADD COLUMN active_arrival_order_guard TINYINT
                GENERATED ALWAYS AS (
                    CASE
                        WHEN doctor_id IS NOT NULL
                            AND arrival_order_slot_hour IS NOT NULL
                            AND arrival_order IS NOT NULL
                            AND status NOT IN ('cancelled', 'expired')
                            AND deleted_at IS NULL
                        THEN 1
                        ELSE NULL
                    END
                ) STORED"
            );

            DB::statement(
                'CREATE UNIQUE INDEX appt_bookings_doctor_date_hour_arrival_order_unique
                ON appointment_bookings (doctor_id, appointment_date, arrival_order_slot_hour, arrival_order, active_arrival_order_guard)'
            );
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS appt_bookings_doctor_date_hour_arrival_order_unique');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            Schema::table('appointment_bookings', function (Blueprint $table): void {
                $table->dropUnique('appt_bookings_doctor_date_hour_arrival_order_unique');
            });

            DB::statement('ALTER TABLE appointment_bookings DROP COLUMN active_arrival_order_guard');
        }

        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->dropIndex('appt_bookings_date_doc_hour_idx');
            $table->dropConstrainedForeignId('checked_in_by_user_id');
            $table->dropConstrainedForeignId('rescheduled_by_user_id');
            $table->dropColumn([
                'checked_in_at',
                'rescheduled_at',
                'arrival_order',
                'arrival_order_slot_hour',
                'insurance_provider',
                'insurance_approval_code',
            ]);
        });
    }
};
