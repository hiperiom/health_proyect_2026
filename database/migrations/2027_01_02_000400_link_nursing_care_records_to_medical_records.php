<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nursing_care_records')) {
            return;
        }

        Schema::table('nursing_care_records', function (Blueprint $table) {
            if (! Schema::hasColumn('nursing_care_records', 'medical_record_id')) {
                $table->foreignId('medical_record_id')
                    ->nullable()
                    ->after('staff_shift_id')
                    ->constrained('medical_records')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('nursing_care_records', 'clinical_episode_id')) {
                $table->foreignId('clinical_episode_id')
                    ->nullable()
                    ->after('medical_record_id')
                    ->constrained('clinical_episodes')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('nursing_care_records')) {
            return;
        }

        Schema::table('nursing_care_records', function (Blueprint $table) {
            if (Schema::hasColumn('nursing_care_records', 'clinical_episode_id')) {
                $table->dropConstrainedForeignId('clinical_episode_id');
            }

            if (Schema::hasColumn('nursing_care_records', 'medical_record_id')) {
                $table->dropConstrainedForeignId('medical_record_id');
            }
        });
    }
};
