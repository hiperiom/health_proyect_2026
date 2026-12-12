<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('doctors')) {
            return;
        }

        Schema::table('doctors', function (Blueprint $table): void {
            if (! Schema::hasColumn('doctors', 'rating_average')) {
                $table->decimal('rating_average', 3, 2)
                    ->default(0)
                    ->after('bio');
            }

            if (! Schema::hasColumn('doctors', 'rating_count')) {
                $table->unsignedInteger('rating_count')
                    ->default(0)
                    ->after('rating_average');
            }
        });

        $presets = [
            [4.90, 42],
            [4.80, 31],
            [4.70, 27],
            [5.00, 19],
            [4.60, 15],
        ];

        $doctorIds = DB::table('doctors')
            ->where('rating_count', 0)
            ->orderBy('id')
            ->pluck('id');

        foreach ($doctorIds as $index => $doctorId) {
            [$average, $count] = $presets[$index % count($presets)];

            DB::table('doctors')
                ->where('id', $doctorId)
                ->update([
                    'rating_average' => $average,
                    'rating_count' => $count,
                ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('doctors')) {
            return;
        }

        Schema::table('doctors', function (Blueprint $table): void {
            if (Schema::hasColumn('doctors', 'rating_count')) {
                $table->dropColumn('rating_count');
            }

            if (Schema::hasColumn('doctors', 'rating_average')) {
                $table->dropColumn('rating_average');
            }
        });
    }
};
