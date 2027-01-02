<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mrn_sequences')) {
            Schema::create('mrn_sequences', function (Blueprint $table) {
                $table->unsignedSmallInteger('year')->primary();
                $table->unsignedInteger('last_sequence')->default(0);
                $table->timestamp('updated_at')->nullable();
            });
        }

        if (Schema::hasTable('appointment_bookings')) {
            Schema::table('appointment_bookings', function (Blueprint $table) {
                if (! Schema::hasColumn('appointment_bookings', 'medical_record_id')) {
                    $table->foreignId('medical_record_id')
                        ->nullable()
                        ->after('patient_user_id')
                        ->constrained('medical_records')
                        ->restrictOnDelete();
                }

                if (! Schema::hasColumn('appointment_bookings', 'clinical_episode_id')) {
                    $table->foreignId('clinical_episode_id')
                        ->nullable()
                        ->after('medical_record_id')
                        ->constrained('clinical_episodes')
                        ->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('clinical_episodes')) {
            Schema::table('clinical_episodes', function (Blueprint $table) {
                if (! Schema::hasColumn('clinical_episodes', 'appointment_booking_id')) {
                    $table->foreignId('appointment_booking_id')
                        ->nullable()
                        ->unique()
                        ->after('medical_record_id')
                        ->constrained('appointment_bookings')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('clinical_episodes', 'modality')) {
                    $table->string('modality', 30)
                        ->nullable()
                        ->index()
                        ->after('episode_type');
                }

                if (! Schema::hasColumn('clinical_episodes', 'encounter_status')) {
                    $table->string('encounter_status', 30)
                        ->default('planned')
                        ->index()
                        ->after('status');
                }

                if (! Schema::hasColumn('clinical_episodes', 'coding_system')) {
                    $table->string('coding_system', 16)
                        ->default('ICD-11')
                        ->after('chief_complaint');
                }

                if (! Schema::hasColumn('clinical_episodes', 'signed_at')) {
                    $table->timestamp('signed_at')
                        ->nullable()
                        ->after('closed_at');
                }

                if (! Schema::hasColumn('clinical_episodes', 'signed_by_user_id')) {
                    $table->foreignId('signed_by_user_id')
                        ->nullable()
                        ->after('signed_at')
                        ->constrained('users')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('clinical_episodes', 'signature_hash')) {
                    $table->string('signature_hash', 64)
                        ->nullable()
                        ->after('signed_by_user_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('clinical_episodes')) {
            Schema::table('clinical_episodes', function (Blueprint $table) {
                if (Schema::hasColumn('clinical_episodes', 'signature_hash')) {
                    $table->dropColumn('signature_hash');
                }
                if (Schema::hasColumn('clinical_episodes', 'signed_by_user_id')) {
                    $table->dropConstrainedForeignId('signed_by_user_id');
                }
                if (Schema::hasColumn('clinical_episodes', 'signed_at')) {
                    $table->dropColumn('signed_at');
                }
                if (Schema::hasColumn('clinical_episodes', 'coding_system')) {
                    $table->dropColumn('coding_system');
                }
                if (Schema::hasColumn('clinical_episodes', 'encounter_status')) {
                    $table->dropColumn('encounter_status');
                }
                if (Schema::hasColumn('clinical_episodes', 'modality')) {
                    $table->dropColumn('modality');
                }
                if (Schema::hasColumn('clinical_episodes', 'appointment_booking_id')) {
                    $table->dropConstrainedForeignId('appointment_booking_id');
                }
            });
        }

        if (Schema::hasTable('appointment_bookings')) {
            Schema::table('appointment_bookings', function (Blueprint $table) {
                if (Schema::hasColumn('appointment_bookings', 'clinical_episode_id')) {
                    $table->dropConstrainedForeignId('clinical_episode_id');
                }
                if (Schema::hasColumn('appointment_bookings', 'medical_record_id')) {
                    $table->dropConstrainedForeignId('medical_record_id');
                }
            });
        }

        Schema::dropIfExists('mrn_sequences');
    }
};
