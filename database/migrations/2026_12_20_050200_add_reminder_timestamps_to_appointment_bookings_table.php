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
        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->timestamp('reminder_48h_sent_at')->nullable()->after('expired_at');
            $table->timestamp('reminder_24h_sent_at')->nullable()->after('reminder_48h_sent_at');
            $table->index(['status', 'appointment_date'], 'appointment_bookings_status_date_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->dropIndex('appointment_bookings_status_date_idx');
            $table->dropColumn(['reminder_48h_sent_at', 'reminder_24h_sent_at']);
        });
    }
};
