<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('health_centers')) {
            Schema::create('health_centers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 255);
                $table->string('center_type', 50)->default('clinica')->index();
                $table->string('tax_id', 40)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('email', 191)->nullable();
                $table->text('description')->nullable();
                $table->string('google_maps_url', 1000)->nullable();
                $table->string('image', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (Schema::hasTable('ambulatories') && ! Schema::hasColumn('ambulatories', 'health_center_id')) {
            Schema::table('ambulatories', function (Blueprint $table) {
                $table->foreignId('health_center_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('health_centers')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ambulatories') && Schema::hasColumn('ambulatories', 'health_center_id')) {
            Schema::table('ambulatories', function (Blueprint $table) {
                $table->dropConstrainedForeignId('health_center_id');
            });
        }

        Schema::dropIfExists('health_centers');
    }
};
