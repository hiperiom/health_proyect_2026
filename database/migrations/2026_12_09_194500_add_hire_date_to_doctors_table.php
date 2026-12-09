<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('doctors', 'hire_date')) {
            Schema::table('doctors', function (Blueprint $table): void {
                $table->date('hire_date')
                    ->nullable()
                    ->after('license_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('doctors', 'hire_date')) {
            Schema::table('doctors', function (Blueprint $table): void {
                $table->dropColumn('hire_date');
            });
        }
    }
};
