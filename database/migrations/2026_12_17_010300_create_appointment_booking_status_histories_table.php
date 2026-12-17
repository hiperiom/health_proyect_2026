<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointment_booking_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('appointment_booking_id')
                ->constrained('appointment_bookings')
                ->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40);
            $table->string('event_type', 40)->default('transition');
            $table->foreignId('changed_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('changed_by_role', 50)->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['appointment_booking_id', 'created_at'], 'appt_status_history_booking_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_booking_status_histories');
    }
};
