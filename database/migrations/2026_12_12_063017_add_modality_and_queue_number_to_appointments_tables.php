<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->string('appointment_modality', 30)
                ->default('in_person')
                ->after('visibility')
                ->index();
            $table->json('modality_distribution')
                ->nullable()
                ->after('appointment_modality');
        });

        Schema::table('appointment_slots', function (Blueprint $table): void {
            $table->string('appointment_modality', 30)
                ->default('in_person')
                ->after('slot_type')
                ->index();
            $table->unsignedSmallInteger('queue_number')
                ->nullable()
                ->after('appointment_modality')
                ->index();
        });

        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->string('appointment_modality', 30)
                ->default('in_person')
                ->after('appointment_slot_id')
                ->index();
            $table->unsignedSmallInteger('queue_number')
                ->nullable()
                ->after('appointment_modality');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->dropIndex(['appointment_modality']);
            $table->dropColumn(['appointment_modality', 'queue_number']);
        });

        Schema::table('appointment_slots', function (Blueprint $table): void {
            $table->dropIndex(['appointment_modality']);
            $table->dropIndex(['queue_number']);
            $table->dropColumn(['appointment_modality', 'queue_number']);
        });

        Schema::table('appointment_schedules', function (Blueprint $table): void {
            $table->dropIndex(['appointment_modality']);
            $table->dropColumn(['appointment_modality', 'modality_distribution']);
        });
    }
};
