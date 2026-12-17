<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->foreignId('booked_by_user_id')
                ->nullable()
                ->after('patient_user_id')
                ->constrained('users')
                ->nullOnDelete();
            $table->foreignId('parent_booking_id')
                ->nullable()
                ->after('booked_by_user_id')
                ->constrained('appointment_bookings')
                ->nullOnDelete();
            $table->foreignId('root_booking_id')
                ->nullable()
                ->after('parent_booking_id')
                ->constrained('appointment_bookings')
                ->nullOnDelete();
            $table->unsignedSmallInteger('sequence_number')->default(1)->after('root_booking_id');
            $table->string('finalization_outcome', 30)->nullable()->after('status');
            $table->text('referral_notes')->nullable()->after('finalization_outcome');
            $table->timestamp('confirmed_at')->nullable()->after('referral_notes');
            $table->foreignId('confirmed_by_user_id')
                ->nullable()
                ->after('confirmed_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('confirmed_by_user_id');
            $table->foreignId('cancelled_by_user_id')
                ->nullable()
                ->after('cancelled_at')
                ->constrained('users')
                ->nullOnDelete();
            $table->string('cancellation_reason', 255)->nullable()->after('cancelled_by_user_id');
            $table->timestamp('expired_at')->nullable()->after('cancellation_reason');

            $table->index(['patient_user_id', 'medical_specialty_id', 'status'], 'appt_bookings_patient_spec_status_idx');
            $table->index(['root_booking_id', 'sequence_number'], 'appt_bookings_root_sequence_idx');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->dropIndex('appt_bookings_patient_spec_status_idx');
            $table->dropIndex('appt_bookings_root_sequence_idx');
            $table->dropConstrainedForeignId('booked_by_user_id');
            $table->dropConstrainedForeignId('parent_booking_id');
            $table->dropConstrainedForeignId('root_booking_id');
            $table->dropConstrainedForeignId('confirmed_by_user_id');
            $table->dropConstrainedForeignId('cancelled_by_user_id');
            $table->dropColumn([
                'sequence_number',
                'finalization_outcome',
                'referral_notes',
                'confirmed_at',
                'cancelled_at',
                'cancellation_reason',
                'expired_at',
            ]);
        });
    }
};
