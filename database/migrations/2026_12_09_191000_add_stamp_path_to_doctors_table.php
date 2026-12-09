<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('doctors', 'stamp_path')) {
            Schema::table('doctors', function (Blueprint $table): void {
                $table->string('stamp_path')
                    ->nullable()
                    ->after('signature_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('doctors', 'stamp_path')) {
            Schema::table('doctors', function (Blueprint $table): void {
                $table->dropColumn('stamp_path');
            });
        }
    }
};
