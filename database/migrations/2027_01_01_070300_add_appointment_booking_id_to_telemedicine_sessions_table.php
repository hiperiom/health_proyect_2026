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
        if (! Schema::hasTable('telemedicine_sessions') || Schema::hasColumn('telemedicine_sessions', 'appointment_booking_id')) {
            return;
        }

        Schema::table('telemedicine_sessions', function (Blueprint $table): void {
            $table->foreignId('appointment_booking_id')
                ->nullable()
                ->after('id')
                ->constrained('appointment_bookings')
                ->nullOnDelete();

            $table->unique('appointment_booking_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('telemedicine_sessions') || ! Schema::hasColumn('telemedicine_sessions', 'appointment_booking_id')) {
            return;
        }

        Schema::table('telemedicine_sessions', function (Blueprint $table): void {
            $table->dropUnique(['appointment_booking_id']);
            $table->dropConstrainedForeignId('appointment_booking_id');
        });
    }
};
