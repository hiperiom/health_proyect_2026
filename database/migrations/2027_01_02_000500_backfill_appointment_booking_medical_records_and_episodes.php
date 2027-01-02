<?php

declare(strict_types=1);

use App\Actions\MedicalRecord\ProvisionAppointmentEncounterAction;
use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (
            ! Schema::hasTable('appointment_bookings')
            || ! Schema::hasTable('medical_records')
            || ! Schema::hasTable('clinical_episodes')
        ) {
            return;
        }

        /** @var ProvisionAppointmentEncounterAction $provisionAction */
        $provisionAction = app(ProvisionAppointmentEncounterAction::class);

        AppointmentBooking::query()
            ->whereNotNull('patient_user_id')
            ->where(function ($query): void {
                $query->whereNull('medical_record_id')
                    ->orWhereNull('clinical_episode_id');
            })
            ->orderBy('id')
            ->chunkById(100, function ($bookings) use ($provisionAction): void {
                foreach ($bookings as $booking) {
                    if (! User::query()->whereKey($booking->patient_user_id)->exists()) {
                        continue;
                    }

                    $provisionAction->execute($booking);
                }
            });
    }

    public function down(): void
    {
        // Non-destructive backfill migration; records are preserved on rollback.
    }
};
