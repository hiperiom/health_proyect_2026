<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('medical_records')) {
            Schema::create('medical_records', function (Blueprint $table) {
                $table->id();
                $table->string('mrn', 32)->unique();
                $table->uuid('fhir_uuid')->unique();
                $table->foreignId('patient_user_id')
                    ->unique()
                    ->constrained('users')
                    ->cascadeOnDelete();
                $table->string('blood_type', 16)->nullable();
                $table->json('allergies')->nullable();
                $table->text('medical_history')->nullable();
                $table->text('surgical_history')->nullable();
                $table->text('family_history')->nullable();
                $table->json('chronic_medications')->nullable();
                $table->string('emergency_contact_name', 140)->nullable();
                $table->string('emergency_contact_phone', 40)->nullable();
                $table->string('emergency_contact_relationship', 60)->nullable();
                $table->string('status', 20)->default('active')->index();
                $table->foreignId('opened_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('opened_at')->useCurrent();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('clinical_episodes')) {
            Schema::create('clinical_episodes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medical_record_id')
                    ->constrained('medical_records')
                    ->cascadeOnDelete();
                $table->string('episode_code', 32)->unique();
                $table->string('episode_type', 30)->index();
                $table->string('status', 20)->default('open')->index();
                $table->string('triage_level', 15)->nullable();
                $table->foreignId('ambulatory_id')
                    ->nullable()
                    ->constrained('ambulatories')
                    ->nullOnDelete();
                $table->foreignId('medical_specialty_id')
                    ->nullable()
                    ->constrained('medical_specialties')
                    ->nullOnDelete();
                $table->foreignId('attending_doctor_id')
                    ->nullable()
                    ->constrained('doctors')
                    ->nullOnDelete();
                $table->string('chief_complaint', 255);
                $table->string('primary_diagnosis_code', 30)->nullable();
                $table->string('primary_diagnosis_name', 191)->nullable();
                $table->text('discharge_summary')->nullable();
                $table->foreignId('opened_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('opened_at')->useCurrent();
                $table->timestamp('closed_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('clinical_activities')) {
            Schema::create('clinical_activities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medical_record_id')
                    ->constrained('medical_records')
                    ->cascadeOnDelete();
                $table->foreignId('clinical_episode_id')
                    ->nullable()
                    ->constrained('clinical_episodes')
                    ->nullOnDelete();
                $table->string('activity_code', 32)->unique();
                $table->string('activity_type', 30)->index();
                $table->string('title', 191);
                $table->foreignId('medical_specialty_id')
                    ->nullable()
                    ->constrained('medical_specialties')
                    ->nullOnDelete();
                $table->foreignId('doctor_id')
                    ->nullable()
                    ->constrained('doctors')
                    ->nullOnDelete();
                $table->foreignId('ambulatory_id')
                    ->nullable()
                    ->constrained('ambulatories')
                    ->nullOnDelete();
                $table->foreignId('appointment_booking_id')
                    ->nullable()
                    ->constrained('appointment_bookings')
                    ->nullOnDelete();
                $table->text('subjective')->nullable();
                $table->text('objective')->nullable();
                $table->text('assessment')->nullable();
                $table->text('plan')->nullable();
                $table->json('vitals')->nullable();
                $table->string('diagnosis_code', 30)->nullable();
                $table->string('diagnosis_name', 191)->nullable();
                $table->string('lab_test_name', 160)->nullable();
                $table->text('lab_result_summary')->nullable();
                $table->string('lab_reference_range', 120)->nullable();
                $table->string('lab_flag', 20)->nullable();
                $table->foreignId('performed_by_user_id')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_activities');
        Schema::dropIfExists('clinical_episodes');
        Schema::dropIfExists('medical_records');
    }
};
