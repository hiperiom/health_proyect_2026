<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('telemedicine_sessions') || Schema::hasColumn('telemedicine_sessions', 'invite_token_expires_at')) {
            return;
        }

        Schema::table('telemedicine_sessions', function (Blueprint $table): void {
            $table->timestamp('invite_token_expires_at')
                ->nullable()
                ->after('invite_token')
                ->index();
        });

        DB::table('telemedicine_sessions')
            ->whereNull('invite_token_expires_at')
            ->select(['id', 'scheduled_at', 'created_at'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $baseRaw = $row->scheduled_at ?? $row->created_at;
                    $base = $baseRaw !== null ? CarbonImmutable::parse($baseRaw) : CarbonImmutable::now();

                    DB::table('telemedicine_sessions')
                        ->where('id', $row->id)
                        ->update([
                            'invite_token_expires_at' => $base->addHours(4),
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('telemedicine_sessions') || ! Schema::hasColumn('telemedicine_sessions', 'invite_token_expires_at')) {
            return;
        }

        Schema::table('telemedicine_sessions', function (Blueprint $table): void {
            $table->dropIndex(['invite_token_expires_at']);
            $table->dropColumn('invite_token_expires_at');
        });
    }
};
