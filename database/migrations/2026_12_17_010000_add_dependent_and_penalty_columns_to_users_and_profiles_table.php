<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
            $table->boolean('is_dependent_account')->default(false)->after('status');
            $table->timestamp('booking_penalty_until')->nullable()->after('is_dependent_account');
        });

        Schema::table('users_profiles', function (Blueprint $table): void {
            $table->string('dni', 50)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['is_dependent_account', 'booking_penalty_until']);
        });
    }
};
