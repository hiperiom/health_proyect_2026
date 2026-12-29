<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('health_center_nurse')) {
            Schema::create('health_center_nurse', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('health_center_id')->constrained('health_centers')->cascadeOnDelete();
                $table->foreignId('nurse_id')->constrained('nurses')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['health_center_id', 'nurse_id'], 'hc_nurse_unique');
            });
        }

        if (! Schema::hasTable('ambulatory_nurse')) {
            Schema::create('ambulatory_nurse', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ambulatory_id')->constrained('ambulatories')->cascadeOnDelete();
                $table->foreignId('nurse_id')->constrained('nurses')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['ambulatory_id', 'nurse_id'], 'amb_nurse_unique');
            });
        }

        if (! Schema::hasTable('assistance_staff_health_center')) {
            Schema::create('assistance_staff_health_center', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('health_center_id')->constrained('health_centers')->cascadeOnDelete();
                $table->foreignId('assistance_staff_id')->constrained('assistance_staff')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['health_center_id', 'assistance_staff_id'], 'hc_asst_staff_unique');
            });
        }

        if (! Schema::hasTable('ambulatory_assistance_staff')) {
            Schema::create('ambulatory_assistance_staff', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ambulatory_id')->constrained('ambulatories')->cascadeOnDelete();
                $table->foreignId('assistance_staff_id')->constrained('assistance_staff')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['ambulatory_id', 'assistance_staff_id'], 'amb_asst_staff_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ambulatory_assistance_staff');
        Schema::dropIfExists('assistance_staff_health_center');
        Schema::dropIfExists('ambulatory_nurse');
        Schema::dropIfExists('health_center_nurse');
    }
};
