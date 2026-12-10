<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modules', function (Blueprint $table): void {
            $table->string('type', 30)->default('crud')->after('display_name')->index();
        });

        DB::table('modules')
            ->whereNull('type')
            ->orWhere('type', '')
            ->update(['type' => 'crud']);
    }

    public function down(): void
    {
        Schema::table('modules', function (Blueprint $table): void {
            $table->dropIndex(['type']);
            $table->dropColumn('type');
        });
    }
};
