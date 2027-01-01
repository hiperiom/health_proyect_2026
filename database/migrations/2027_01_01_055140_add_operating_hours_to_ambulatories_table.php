<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('ambulatories')) {
            return;
        }

        Schema::table('ambulatories', function (Blueprint $table): void {
            if (! Schema::hasColumn('ambulatories', 'opening_time')) {
                $table->string('opening_time', 5)->default('07:00')->after('google_maps_url');
            }

            if (! Schema::hasColumn('ambulatories', 'closing_time')) {
                $table->string('closing_time', 5)->default('18:00')->after('opening_time');
            }
        });

        DB::table('ambulatories')
            ->where(function ($query): void {
                $query->whereNull('opening_time')->orWhere('opening_time', '');
            })
            ->update(['opening_time' => '07:00']);

        DB::table('ambulatories')
            ->where(function ($query): void {
                $query->whereNull('closing_time')->orWhere('closing_time', '');
            })
            ->update(['closing_time' => '18:00']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('ambulatories')) {
            return;
        }

        Schema::table('ambulatories', function (Blueprint $table): void {
            $columnsToDrop = [];

            if (Schema::hasColumn('ambulatories', 'opening_time')) {
                $columnsToDrop[] = 'opening_time';
            }

            if (Schema::hasColumn('ambulatories', 'closing_time')) {
                $columnsToDrop[] = 'closing_time';
            }

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
