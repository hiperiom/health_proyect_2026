<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('medical_specialty_id')->constrained('medical_specialties')->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->string('consulting_room', 100)->nullable();
            $table->string('period_type', 20)->default('weekly')->index();
            $table->date('start_date')->index();
            $table->date('end_date')->index();
            $table->string('shift_preset', 20)->default('full_day');
            $table->string('start_time', 5)->default('08:00');
            $table->string('end_time', 5)->default('16:00');
            $table->string('break_start_time', 5)->nullable()->default('12:00');
            $table->string('break_end_time', 5)->nullable()->default('13:00');
            $table->unsignedTinyInteger('patients_per_hour')->default(2);
            $table->string('visibility', 20)->default('public')->index();
            $table->json('work_days');
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('appointment_slots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_schedule_id')->nullable()->constrained('appointment_schedules')->cascadeOnDelete();
            $table->foreignId('medical_specialty_id')->constrained('medical_specialties')->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->string('consulting_room', 100)->nullable();
            $table->date('slot_date')->index();
            $table->string('start_time', 5);
            $table->string('end_time', 5);
            $table->string('slot_type', 20)->default('attention')->index();
            $table->string('visibility', 20)->default('public')->index();
            $table->unsignedTinyInteger('capacity')->default(1);
            $table->string('status', 20)->default('available')->index();
            $table->string('patient_name', 150)->nullable();
            $table->string('notes', 300)->nullable();
            $table->timestamps();

            $table->index(['slot_date', 'medical_specialty_id'], 'slots_date_specialty_idx');
            $table->index(['slot_date', 'doctor_id'], 'slots_date_doctor_idx');
            $table->index(['appointment_schedule_id', 'slot_date'], 'slots_schedule_date_idx');
        });

        Schema::create('non_working_days', function (Blueprint $table): void {
            $table->id();
            $table->date('date')->index();
            $table->string('title', 150);
            $table->string('type', 30)->default('holiday')->index();
            $table->foreignId('medical_specialty_id')->nullable()->constrained('medical_specialties')->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->boolean('is_recurring')->default(false)->index();
            $table->string('notes', 300)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('non_working_days');
        Schema::dropIfExists('appointment_slots');
        Schema::dropIfExists('appointment_schedules');
    }
};
