<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('telemedicine_sessions') && ! Schema::hasColumn('telemedicine_sessions', 'invite_token')) {
            Schema::table('telemedicine_sessions', function (Blueprint $table) {
                $table->string('invite_token', 64)->nullable()->unique()->after('openvidu_session_id');
            });
        }

        if (Schema::hasTable('telemedicine_sessions') && Schema::hasColumn('telemedicine_sessions', 'invite_token')) {
            $rows = DB::table('telemedicine_sessions')
                ->whereNull('invite_token')
                ->orWhere('invite_token', '')
                ->get(['id']);

            foreach ($rows as $row) {
                DB::table('telemedicine_sessions')
                    ->where('id', $row->id)
                    ->update(['invite_token' => Str::random(48)]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('telemedicine_sessions') && Schema::hasColumn('telemedicine_sessions', 'invite_token')) {
            Schema::table('telemedicine_sessions', function (Blueprint $table) {
                $table->dropUnique(['invite_token']);
                $table->dropColumn('invite_token');
            });
        }
    }
};
