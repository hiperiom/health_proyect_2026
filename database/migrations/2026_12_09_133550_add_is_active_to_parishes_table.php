<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parishes') || Schema::hasColumn('parishes', 'is_active')) {
            return;
        }

        Schema::table('parishes', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->index()->after('municipality_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('parishes') || ! Schema::hasColumn('parishes', 'is_active')) {
            return;
        }

        Schema::table('parishes', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
