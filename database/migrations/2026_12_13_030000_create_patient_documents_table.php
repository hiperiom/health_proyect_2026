<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('patient_documents')) {
            Schema::create('patient_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('patient_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('appointment_booking_id')->nullable()->constrained('appointment_bookings')->nullOnDelete();
                $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('description', 255);
                $table->date('document_date');
                $table->string('original_name', 255);
                $table->string('stored_path', 500);
                $table->string('disk', 40)->default('local');
                $table->string('mime_type', 100)->default('application/pdf');
                $table->unsignedBigInteger('size_bytes');
                $table->timestamps();
                $table->softDeletes();

                $table->index(['patient_user_id', 'document_date']);
                $table->index(['patient_user_id', 'created_at']);
                $table->index('appointment_booking_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_documents');
    }
};
