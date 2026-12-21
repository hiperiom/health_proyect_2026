<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columnsToDrop = array_values(array_filter(
            ['insurance_provider', 'insurance_approval_code'],
            static fn (string $column): bool => Schema::hasColumn('appointment_bookings', $column),
        ));

        if ($columnsToDrop === []) {
            return;
        }

        Schema::table('appointment_bookings', function (Blueprint $table) use ($columnsToDrop): void {
            $table->dropColumn($columnsToDrop);
        });
    }

    public function down(): void
    {
        Schema::table('appointment_bookings', function (Blueprint $table): void {
            if (! Schema::hasColumn('appointment_bookings', 'insurance_provider')) {
                $table->string('insurance_provider', 120)->nullable()->after('consultation_reason');
            }

            if (! Schema::hasColumn('appointment_bookings', 'insurance_approval_code')) {
                $table->string('insurance_approval_code', 80)->nullable()->after('insurance_provider');
            }
        });
    }
};
