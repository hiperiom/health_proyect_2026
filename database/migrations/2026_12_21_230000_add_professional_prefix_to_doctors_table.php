<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('doctors', 'professional_prefix')) {
            return;
        }

        Schema::table('doctors', function (Blueprint $table): void {
            $table->string('professional_prefix', 20)->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('doctors', 'professional_prefix')) {
            return;
        }

        Schema::table('doctors', function (Blueprint $table): void {
            $table->dropColumn('professional_prefix');
        });
    }
};
