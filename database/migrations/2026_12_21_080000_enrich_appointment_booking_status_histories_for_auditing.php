<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointment_booking_status_histories', function (Blueprint $table): void {
            $table->string('action_category', 32)->default('lifecycle')->after('event_type');
            $table->string('source', 64)->nullable()->after('action_category');
            $table->json('old_values')->nullable()->after('notes');
            $table->json('new_values')->nullable()->after('old_values');
            $table->string('ip_address', 45)->nullable()->after('metadata');
            $table->string('user_agent', 512)->nullable()->after('ip_address');

            $table->index(['appointment_booking_id', 'event_type'], 'appt_status_history_booking_event_idx');
            $table->index(['appointment_booking_id', 'action_category'], 'appt_status_history_booking_cat_idx');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_booking_status_histories', function (Blueprint $table): void {
            $table->dropIndex('appt_status_history_booking_event_idx');
            $table->dropIndex('appt_status_history_booking_cat_idx');
            $table->dropColumn([
                'action_category',
                'source',
                'old_values',
                'new_values',
                'ip_address',
                'user_agent',
            ]);
        });
    }
};
