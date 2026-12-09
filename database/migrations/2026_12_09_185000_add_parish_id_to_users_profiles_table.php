<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users_profiles', 'parish_id')) {
            Schema::table('users_profiles', function (Blueprint $table): void {
                $table->foreignId('parish_id')
                    ->nullable()
                    ->after('municipality_id')
                    ->constrained('parishes')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users_profiles', 'parish_id')) {
            Schema::table('users_profiles', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('parish_id');
            });
        }
    }
};
