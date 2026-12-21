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
            $table->timestamp('called_at')->nullable()->after('checked_in_by_user_id');
            $table->foreignId('called_by_user_id')->nullable()->after('called_at')->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('call_count')->default(0)->after('called_by_user_id');
            $table->timestamp('deferred_at')->nullable()->after('call_count');
            $table->foreignId('deferred_by_user_id')->nullable()->after('deferred_at')->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('deferred_count')->default(0)->after('deferred_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('appointment_bookings', function (Blueprint $table): void {
            $table->dropForeign(['called_by_user_id']);
            $table->dropForeign(['deferred_by_user_id']);
            $table->dropColumn([
                'called_at',
                'called_by_user_id',
                'call_count',
                'deferred_at',
                'deferred_by_user_id',
                'deferred_count',
            ]);
        });
    }
};
