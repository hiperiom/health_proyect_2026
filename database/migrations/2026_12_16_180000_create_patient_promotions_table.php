<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_promotions', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->string('description', 300);
            $table->string('badge_label', 40);
            $table->string('icon', 40)->default('heart-pulse');
            $table->string('cta_label', 60)->default('Aprovechar oferta');
            $table->string('cta_variant', 20)->default('primary');
            $table->string('appointment_modality', 20)->nullable();
            $table->text('terms')->nullable();
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->unsignedSmallInteger('display_order')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'is_featured', 'display_order'], 'patient_promotions_visibility_idx');
            $table->index(['starts_at', 'ends_at'], 'patient_promotions_validity_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_promotions');
    }
};
