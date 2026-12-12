<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('health_center_medical_specialty')) {
            Schema::create('health_center_medical_specialty', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('health_center_id')->constrained('health_centers')->cascadeOnDelete();
                $table->foreignId('medical_specialty_id')->constrained('medical_specialties')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['health_center_id', 'medical_specialty_id'], 'hc_med_spec_unique');
            });
        }

        if (! Schema::hasTable('health_center_doctor')) {
            Schema::create('health_center_doctor', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('health_center_id')->constrained('health_centers')->cascadeOnDelete();
                $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['health_center_id', 'doctor_id'], 'hc_doctor_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('health_center_doctor');
        Schema::dropIfExists('health_center_medical_specialty');
    }
};
