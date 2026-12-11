<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ambulatory_medical_specialty')) {
            Schema::create('ambulatory_medical_specialty', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ambulatory_id')->constrained('ambulatories')->cascadeOnDelete();
                $table->foreignId('medical_specialty_id')->constrained('medical_specialties')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['ambulatory_id', 'medical_specialty_id'], 'amb_med_spec_unique');
            });
        }

        if (! Schema::hasTable('ambulatory_doctor')) {
            Schema::create('ambulatory_doctor', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ambulatory_id')->constrained('ambulatories')->cascadeOnDelete();
                $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['ambulatory_id', 'doctor_id'], 'amb_doctor_unique');
            });
        }

        if (Schema::hasTable('appointment_bookings')) {
            Schema::table('appointment_bookings', function (Blueprint $table): void {
                if (! Schema::hasColumn('appointment_bookings', 'health_center_id')) {
                    $table->foreignId('health_center_id')
                        ->nullable()
                        ->after('patient_user_id')
                        ->constrained('health_centers')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('appointment_bookings', 'ambulatory_id')) {
                    $table->foreignId('ambulatory_id')
                        ->nullable()
                        ->after('health_center_id')
                        ->constrained('ambulatories')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('appointment_bookings', 'appointment_slot_id')) {
                    $table->foreignId('appointment_slot_id')
                        ->nullable()
                        ->after('doctor_id')
                        ->constrained('appointment_slots')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('appointment_bookings')) {
            Schema::table('appointment_bookings', function (Blueprint $table): void {
                if (Schema::hasColumn('appointment_bookings', 'appointment_slot_id')) {
                    $table->dropConstrainedForeignId('appointment_slot_id');
                }
                if (Schema::hasColumn('appointment_bookings', 'ambulatory_id')) {
                    $table->dropConstrainedForeignId('ambulatory_id');
                }
                if (Schema::hasColumn('appointment_bookings', 'health_center_id')) {
                    $table->dropConstrainedForeignId('health_center_id');
                }
            });
        }

        Schema::dropIfExists('ambulatory_doctor');
        Schema::dropIfExists('ambulatory_medical_specialty');
    }
};
