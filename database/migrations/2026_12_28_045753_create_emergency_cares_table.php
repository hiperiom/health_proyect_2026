<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emergency_cares', function (Blueprint $table): void {
            $table->id();
            $table->string('event_code', 32)->unique();
            $table->foreignId('patient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_unidentified')->default(false)->index();
            $table->string('unidentified_alias', 150)->nullable();
            $table->text('unidentified_notes')->nullable();
            $table->foreignId('medical_record_id')->nullable()->constrained('medical_records')->nullOnDelete();
            $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
            $table->foreignId('health_center_id')->nullable()->constrained('health_centers')->nullOnDelete();
            $table->foreignId('ambulatory_id')->nullable()->constrained('ambulatories')->nullOnDelete();
            $table->string('event_type', 40)->index();
            $table->string('triage_level', 10)->index();
            $table->string('status', 30)->default('in_attention')->index();
            $table->timestamp('arrived_at')->index();
            $table->timestamp('discharged_at')->nullable();
            $table->string('incident_location', 255)->nullable();
            $table->text('chief_complaint');
            $table->json('initial_vitals')->nullable();
            $table->text('procedures_applied')->nullable();
            $table->text('clinical_notes')->nullable();
            $table->text('outcome_notes')->nullable();
            $table->foreignId('registered_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('emergency_care_doctor', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('emergency_care_id')->constrained('emergency_cares')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->string('role_note', 100)->nullable();
            $table->timestamps();

            $table->unique(['emergency_care_id', 'doctor_id']);
        });

        Schema::create('emergency_care_nurse', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('emergency_care_id')->constrained('emergency_cares')->cascadeOnDelete();
            $table->foreignId('nurse_id')->constrained('nurses')->cascadeOnDelete();
            $table->string('role_note', 100)->nullable();
            $table->timestamps();

            $table->unique(['emergency_care_id', 'nurse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emergency_care_nurse');
        Schema::dropIfExists('emergency_care_doctor');
        Schema::dropIfExists('emergency_cares');
    }
};
