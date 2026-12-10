<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->foreignId('consulting_room_id')
                ->nullable()
                ->after('doctor_id')
                ->constrained('consulting_rooms')
                ->nullOnDelete();
        });

        Schema::table('appointment_slots', function (Blueprint $table): void {
            $table->foreignId('consulting_room_id')
                ->nullable()
                ->after('doctor_id')
                ->constrained('consulting_rooms')
                ->nullOnDelete();

            $table->index(['slot_date', 'consulting_room_id'], 'slots_date_room_idx');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_slots', function (Blueprint $table): void {
            $table->dropIndex('slots_date_room_idx');
            $table->dropConstrainedForeignId('consulting_room_id');
        });

        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('consulting_room_id');
        });
    }
};
