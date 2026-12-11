<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'active_health_center_id')) {
                    $table->foreignId('active_health_center_id')
                        ->nullable()
                        ->after('active_role_id')
                        ->constrained('health_centers')
                        ->nullOnDelete();
                }

                if (! Schema::hasColumn('users', 'active_ambulatory_id')) {
                    $table->foreignId('active_ambulatory_id')
                        ->nullable()
                        ->after('active_health_center_id')
                        ->constrained('ambulatories')
                        ->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (Schema::hasColumn('users', 'active_ambulatory_id')) {
                    $table->dropConstrainedForeignId('active_ambulatory_id');
                }

                if (Schema::hasColumn('users', 'active_health_center_id')) {
                    $table->dropConstrainedForeignId('active_health_center_id');
                }
            });
        }
    }
};
