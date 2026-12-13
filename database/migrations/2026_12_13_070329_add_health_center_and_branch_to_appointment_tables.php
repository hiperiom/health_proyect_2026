<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            if (! Schema::hasColumn('appointment_schedules', 'health_center_id')) {
                $table->foreignId('health_center_id')
                    ->nullable()
                    ->after('name')
                    ->constrained('health_centers')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('appointment_schedules', 'ambulatory_id')) {
                $table->foreignId('ambulatory_id')
                    ->nullable()
                    ->after('health_center_id')
                    ->constrained('ambulatories')
                    ->nullOnDelete();
            }
        });

        Schema::table('appointment_slots', function (Blueprint $table): void {
            if (! Schema::hasColumn('appointment_slots', 'health_center_id')) {
                $table->foreignId('health_center_id')
                    ->nullable()
                    ->after('appointment_schedule_id')
                    ->constrained('health_centers')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('appointment_slots', 'ambulatory_id')) {
                $table->foreignId('ambulatory_id')
                    ->nullable()
                    ->after('health_center_id')
                    ->constrained('ambulatories')
                    ->nullOnDelete();

                $table->index(['slot_date', 'ambulatory_id'], 'slots_date_ambulatory_idx');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointment_slots', function (Blueprint $table): void {
            if (Schema::hasColumn('appointment_slots', 'ambulatory_id')) {
                $table->dropIndex('slots_date_ambulatory_idx');
                $table->dropConstrainedForeignId('ambulatory_id');
            }

            if (Schema::hasColumn('appointment_slots', 'health_center_id')) {
                $table->dropConstrainedForeignId('health_center_id');
            }
        });

        Schema::table('appointment_schedules', function (Blueprint $table): void {
            if (Schema::hasColumn('appointment_schedules', 'ambulatory_id')) {
                $table->dropConstrainedForeignId('ambulatory_id');
            }

            if (Schema::hasColumn('appointment_schedules', 'health_center_id')) {
                $table->dropConstrainedForeignId('health_center_id');
            }
        });
    }
};
