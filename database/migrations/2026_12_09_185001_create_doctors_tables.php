<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doctors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('license_number', 80)->nullable()->unique();
            $table->text('bio')->nullable();
            $table->string('signature_path')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('doctor_medical_specialty', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')
                ->constrained('doctors')
                ->cascadeOnDelete();
            $table->foreignId('medical_specialty_id')
                ->constrained('medical_specialties')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['doctor_id', 'medical_specialty_id'], 'doctor_specialty_unique');
        });

        Schema::create('doctor_titles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('doctor_id')
                ->constrained('doctors')
                ->cascadeOnDelete();
            $table->string('title');
            $table->string('institution')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('doctor_titles');
        Schema::dropIfExists('doctor_medical_specialty');
        Schema::dropIfExists('doctors');
    }
};
