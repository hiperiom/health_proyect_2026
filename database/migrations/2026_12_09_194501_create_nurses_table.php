<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nurses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();
            $table->string('license_number', 80)->nullable()->unique();
            $table->string('nursing_level', 40)->index();
            $table->string('service_area', 50)->nullable()->index();
            $table->string('shift', 30)->nullable()->index();
            $table->date('hire_date')->nullable();
            $table->boolean('has_bls_certification')->default(false);
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->string('shift_notes', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nurses');
    }
};
