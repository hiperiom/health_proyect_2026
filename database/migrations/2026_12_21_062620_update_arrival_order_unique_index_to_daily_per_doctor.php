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

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS appt_bookings_doctor_date_hour_arrival_order_unique');
            DB::statement(
                "CREATE UNIQUE INDEX appt_bookings_doctor_date_arrival_order_unique
                ON appointment_bookings (doctor_id, appointment_date, arrival_order)
                WHERE doctor_id IS NOT NULL
                    AND arrival_order IS NOT NULL
                    AND status NOT IN ('cancelled', 'expired')
                    AND deleted_at IS NULL"
            );
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            Schema::table('appointment_bookings', function (Blueprint $table): void {
                $table->dropUnique('appt_bookings_doctor_date_hour_arrival_order_unique');
            });

            DB::statement('ALTER TABLE appointment_bookings DROP COLUMN active_arrival_order_guard');

            DB::statement(
                "ALTER TABLE appointment_bookings
                ADD COLUMN active_arrival_order_guard TINYINT
                GENERATED ALWAYS AS (
                    CASE
                        WHEN doctor_id IS NOT NULL
                            AND arrival_order IS NOT NULL
                            AND status NOT IN ('cancelled', 'expired')
                            AND deleted_at IS NULL
                        THEN 1
                        ELSE NULL
                    END
                ) STORED"
            );

            DB::statement(
                'CREATE UNIQUE INDEX appt_bookings_doctor_date_arrival_order_unique
                ON appointment_bookings (doctor_id, appointment_date, arrival_order, active_arrival_order_guard)'
            );
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS appt_bookings_doctor_date_arrival_order_unique');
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
            Schema::table('appointment_bookings', function (Blueprint $table): void {
                $table->dropUnique('appt_bookings_doctor_date_arrival_order_unique');
            });

            DB::statement('ALTER TABLE appointment_bookings DROP COLUMN active_arrival_order_guard');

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
};
