<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assistance_staff', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('employee_code', 60)->nullable()->unique();
            $table->string('position', 40)->index();
            $table->string('service_area', 40)->nullable()->index();
            $table->string('shift', 30)->nullable()->index();
            $table->string('employment_type', 30)->nullable()->index();
            $table->date('hire_date')->nullable();
            $table->string('workstation', 120)->nullable();
            $table->string('internal_extension', 30)->nullable();
            $table->string('supervisor_name', 120)->nullable();
            $table->boolean('has_biosecurity_training')->default(false)->index();
            $table->string('emergency_contact_name', 120)->nullable();
            $table->string('emergency_contact_phone', 30)->nullable();
            $table->string('operational_notes', 500)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistance_staff');
    }
};
