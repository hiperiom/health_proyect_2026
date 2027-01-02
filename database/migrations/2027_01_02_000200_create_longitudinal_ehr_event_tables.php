<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('patient_allergies')) {
            Schema::create('patient_allergies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->string('substance', 160);
                $table->string('category', 30)->default('medication');
                $table->string('criticality', 20)->default('high');
                $table->string('reaction', 255)->nullable();
                $table->string('clinical_status', 20)->default('active');
                $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('recorded_by_role', 40)->nullable();
                $table->timestamp('recorded_at')->useCurrent();
                $table->timestamps();

                $table->index(['medical_record_id', 'clinical_status']);
            });
        }

        if (! Schema::hasTable('patient_conditions')) {
            Schema::create('patient_conditions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->string('coding_system', 16)->default('ICD-11');
                $table->string('code', 30)->nullable();
                $table->string('display_name', 191);
                $table->string('category', 30)->default('chronic');
                $table->string('severity', 20)->nullable();
                $table->string('clinical_status', 20)->default('active');
                $table->boolean('is_pinned_alert')->default(false);
                $table->date('onset_date')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('recorded_by_role', 40)->nullable();
                $table->timestamps();

                $table->index(['medical_record_id', 'clinical_status']);
                $table->index(['medical_record_id', 'is_pinned_alert']);
            });
        }

        if (! Schema::hasTable('medical_histories')) {
            Schema::create('medical_histories', function (Blueprint $table) {
                $table->id();
                $table->string('history_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->string('category', 30)->index();
                $table->string('title', 191);
                $table->text('description')->nullable();
                $table->string('coding_system', 16)->nullable();
                $table->string('code', 30)->nullable();
                $table->date('event_date')->nullable();
                $table->string('relative_relationship', 60)->nullable();
                $table->string('status', 24)->default('signed')->index();
                $table->string('visibility', 24)->default('patient_visible')->index();
                $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('author_role_slug', 40)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signature_hash', 64)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['medical_record_id', 'category']);
                $table->index(['medical_record_id', 'occurred_at']);
            });
        }

        if (! Schema::hasTable('vital_signs')) {
            Schema::create('vital_signs', function (Blueprint $table) {
                $table->id();
                $table->string('record_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->foreignId('appointment_booking_id')->nullable()->constrained('appointment_bookings')->nullOnDelete();
                $table->decimal('weight_kg', 6, 2)->nullable();
                $table->decimal('height_cm', 5, 2)->nullable();
                $table->decimal('bmi', 5, 2)->nullable();
                $table->unsignedSmallInteger('systolic_bp')->nullable();
                $table->unsignedSmallInteger('diastolic_bp')->nullable();
                $table->unsignedSmallInteger('heart_rate')->nullable();
                $table->unsignedSmallInteger('respiratory_rate')->nullable();
                $table->decimal('temperature_c', 4, 1)->nullable();
                $table->unsignedTinyInteger('spo2')->nullable();
                $table->decimal('glucose_mg_dl', 6, 1)->nullable();
                $table->unsignedTinyInteger('pain_scale')->nullable();
                $table->string('triage_level', 15)->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 24)->default('signed')->index();
                $table->string('visibility', 24)->default('patient_visible')->index();
                $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('author_role_slug', 40)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signature_hash', 64)->nullable();
                $table->timestamp('measured_at')->useCurrent();
                $table->timestamps();

                $table->index(['medical_record_id', 'measured_at']);
            });
        }

        if (! Schema::hasTable('clinical_notes')) {
            Schema::create('clinical_notes', function (Blueprint $table) {
                $table->id();
                $table->string('note_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->foreignId('appointment_booking_id')->nullable()->constrained('appointment_bookings')->nullOnDelete();
                $table->string('note_type', 36)->index();
                $table->string('title', 191);
                $table->foreignId('medical_specialty_id')->nullable()->constrained('medical_specialties')->nullOnDelete();
                $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->foreignId('ambulatory_id')->nullable()->constrained('ambulatories')->nullOnDelete();
                $table->text('subjective')->nullable();
                $table->text('objective')->nullable();
                $table->text('assessment')->nullable();
                $table->text('plan')->nullable();
                $table->string('coding_system', 16)->default('ICD-11');
                $table->string('diagnosis_code', 30)->nullable();
                $table->string('diagnosis_name', 191)->nullable();
                $table->json('secondary_diagnoses')->nullable();
                $table->json('structured_payload')->nullable();
                $table->string('status', 24)->default('draft')->index();
                $table->string('visibility', 24)->default('patient_visible')->index();
                $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('author_role_slug', 40)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signature_hash', 64)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['medical_record_id', 'note_type']);
                $table->index(['medical_record_id', 'status', 'visibility']);
                $table->index(['medical_record_id', 'occurred_at']);
            });
        }

        if (! Schema::hasTable('prescriptions')) {
            Schema::create('prescriptions', function (Blueprint $table) {
                $table->id();
                $table->string('prescription_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->foreignId('appointment_booking_id')->nullable()->constrained('appointment_bookings')->nullOnDelete();
                $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->foreignId('medical_specialty_id')->nullable()->constrained('medical_specialties')->nullOnDelete();
                $table->string('coding_system', 16)->nullable();
                $table->string('diagnosis_code', 30)->nullable();
                $table->string('diagnosis_name', 191)->nullable();
                $table->text('general_instructions')->nullable();
                $table->date('valid_until')->nullable();
                $table->string('status', 24)->default('draft')->index();
                $table->string('visibility', 24)->default('patient_visible')->index();
                $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('author_role_slug', 40)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signature_hash', 64)->nullable();
                $table->timestamp('issued_at')->useCurrent();
                $table->timestamps();

                $table->index(['medical_record_id', 'issued_at']);
            });
        }

        if (! Schema::hasTable('prescription_items')) {
            Schema::create('prescription_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('prescription_id')->constrained('prescriptions')->cascadeOnDelete();
                $table->string('medication_name', 191);
                $table->string('active_ingredient', 191)->nullable();
                $table->string('dosage', 100);
                $table->string('route', 60)->nullable();
                $table->string('frequency', 120);
                $table->unsignedSmallInteger('duration_days')->nullable();
                $table->string('quantity', 60)->nullable();
                $table->text('instructions')->nullable();
                $table->boolean('is_chronic')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('diagnostic_reports')) {
            Schema::create('diagnostic_reports', function (Blueprint $table) {
                $table->id();
                $table->string('order_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->foreignId('appointment_booking_id')->nullable()->constrained('appointment_bookings')->nullOnDelete();
                $table->foreignId('medical_specialty_id')->nullable()->constrained('medical_specialties')->nullOnDelete();
                $table->foreignId('ordered_by_doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->string('order_type', 30)->index();
                $table->string('test_name', 191);
                $table->string('loinc_code', 32)->nullable();
                $table->string('order_status', 30)->default('ordered')->index();
                $table->text('result_summary')->nullable();
                $table->string('reference_range', 160)->nullable();
                $table->string('abnormal_flag', 20)->nullable();
                $table->text('clinical_interpretation')->nullable();
                $table->string('source', 30)->default('institutional')->index();
                $table->string('validation_status', 30)->default('not_required')->index();
                $table->foreignId('validated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('validated_at')->nullable();
                $table->text('validation_notes')->nullable();
                $table->timestamp('released_to_patient_at')->nullable();
                $table->foreignId('patient_document_id')->nullable()->constrained('patient_documents')->nullOnDelete();
                $table->string('status', 24)->default('draft')->index();
                $table->string('visibility', 24)->default('patient_visible')->index();
                $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('author_role_slug', 40)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signature_hash', 64)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamps();

                $table->index(['medical_record_id', 'order_type']);
                $table->index(['medical_record_id', 'source', 'validation_status']);
                $table->index(['medical_record_id', 'occurred_at']);
            });
        }

        if (! Schema::hasTable('hospital_admissions')) {
            Schema::create('hospital_admissions', function (Blueprint $table) {
                $table->id();
                $table->string('admission_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->foreignId('ambulatory_id')->nullable()->constrained('ambulatories')->nullOnDelete();
                $table->foreignId('attending_doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->foreignId('medical_specialty_id')->nullable()->constrained('medical_specialties')->nullOnDelete();
                $table->string('ward_or_room', 120)->nullable();
                $table->string('admission_type', 30)->default('inpatient');
                $table->string('admission_diagnosis_code', 30)->nullable();
                $table->string('admission_diagnosis_name', 191);
                $table->string('discharge_diagnosis_code', 30)->nullable();
                $table->string('discharge_diagnosis_name', 191)->nullable();
                $table->string('coding_system', 16)->default('ICD-11');
                $table->text('epicrisis')->nullable();
                $table->text('discharge_instructions')->nullable();
                $table->timestamp('admitted_at')->useCurrent();
                $table->timestamp('discharged_at')->nullable();
                $table->string('status', 24)->default('draft')->index();
                $table->string('visibility', 24)->default('patient_visible')->index();
                $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('author_role_slug', 40)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signature_hash', 64)->nullable();
                $table->timestamps();

                $table->index(['medical_record_id', 'admitted_at']);
            });
        }

        if (! Schema::hasTable('clinical_procedures')) {
            Schema::create('clinical_procedures', function (Blueprint $table) {
                $table->id();
                $table->string('procedure_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->foreignId('hospital_admission_id')->nullable()->constrained('hospital_admissions')->nullOnDelete();
                $table->foreignId('medical_specialty_id')->nullable()->constrained('medical_specialties')->nullOnDelete();
                $table->foreignId('surgeon_doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
                $table->string('procedure_name', 191);
                $table->string('procedure_code_std', 40)->nullable();
                $table->string('anesthesia_type', 80)->nullable();
                $table->text('operative_note')->nullable();
                $table->text('findings')->nullable();
                $table->text('complications')->nullable();
                $table->text('post_op_instructions')->nullable();
                $table->timestamp('performed_at')->useCurrent();
                $table->string('status', 24)->default('draft')->index();
                $table->string('visibility', 24)->default('patient_visible')->index();
                $table->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('author_role_slug', 40)->nullable();
                $table->timestamp('signed_at')->nullable();
                $table->foreignId('signed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signature_hash', 64)->nullable();
                $table->timestamps();

                $table->index(['medical_record_id', 'performed_at']);
            });
        }

        if (! Schema::hasTable('clinical_addenda')) {
            Schema::create('clinical_addenda', function (Blueprint $table) {
                $table->id();
                $table->string('addendum_code', 32)->unique();
                $table->foreignId('medical_record_id')->constrained('medical_records')->restrictOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->string('amendable_type', 120);
                $table->unsignedBigInteger('amendable_id');
                $table->string('reason_type', 30);
                $table->text('content');
                $table->foreignId('author_user_id')->constrained('users')->restrictOnDelete();
                $table->string('author_role_slug', 40);
                $table->timestamp('signed_at')->useCurrent();
                $table->string('signature_hash', 64);
                $table->timestamps();

                $table->index(['amendable_type', 'amendable_id']);
                $table->index(['medical_record_id', 'signed_at']);
            });
        }

        if (! Schema::hasTable('clinical_audit_logs')) {
            Schema::create('clinical_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('medical_record_id')->nullable()->constrained('medical_records')->nullOnDelete();
                $table->foreignId('clinical_episode_id')->nullable()->constrained('clinical_episodes')->nullOnDelete();
                $table->string('auditable_type', 120)->nullable();
                $table->unsignedBigInteger('auditable_id')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('role_slug', 40)->nullable();
                $table->string('action', 50)->index();
                $table->json('context_summary')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('occurred_at')->useCurrent();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['medical_record_id', 'occurred_at']);
                $table->index(['user_id', 'action']);
                $table->index('clinical_episode_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_audit_logs');
        Schema::dropIfExists('clinical_addenda');
        Schema::dropIfExists('clinical_procedures');
        Schema::dropIfExists('hospital_admissions');
        Schema::dropIfExists('diagnostic_reports');
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('clinical_notes');
        Schema::dropIfExists('vital_signs');
        Schema::dropIfExists('medical_histories');
        Schema::dropIfExists('patient_conditions');
        Schema::dropIfExists('patient_allergies');
    }
};
