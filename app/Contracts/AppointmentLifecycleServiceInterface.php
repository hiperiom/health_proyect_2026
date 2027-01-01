<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\AppointmentBookingStatus;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\User;
use Illuminate\Support\Carbon;

interface AppointmentLifecycleServiceInterface
{
    public function recordInitialCreation(AppointmentBooking $booking, User $actor): AppointmentBookingStatusHistory;

    /**
     * Determine if a patient or representative can cancel/reschedule an appointment (>= 24h before 00:00 of consultation day).
     *
     * @return array{allowed: bool, reason: string|null, deadlineIso: string|null}
     */
    public function canPatientModifyBooking(AppointmentBooking $booking): array;

    /**
     * Check whether the given beneficiary currently has an active no-show penalty.
     *
     * @return array{isPenalized: bool, penaltyUntil: string|null, penaltyUntilFormatted: string|null}
     */
    public function isBeneficiaryPenalized(User $beneficiary): array;

    public function applyNoShowPenaltyIfNeeded(User $beneficiary): ?Carbon;

    public function transitionStatus(
        AppointmentBooking $booking,
        AppointmentBookingStatus $targetStatus,
        User $actor,
        ?string $notes = null,
        bool $bypassSequenceCheck = false,
    ): AppointmentBooking;

    public function cancelBooking(
        AppointmentBooking $booking,
        User $actor,
        string $reason,
        bool $enforce24HourWindow = true,
    ): AppointmentBooking;

    /**
     * Return available future dates/slots for rescheduling the booking (excluding today and its current date).
     *
     * @return array{
     *     today: string,
     *     availability: array{
     *         month: string,
     *         first_available_date: string|null,
     *         available_months: list<string>,
     *         days: array<string, list<array<string, mixed>>>,
     *         day_summaries: array<string, array<string, mixed>>
     *     },
     *     days: list<array{
     *         dateIso: string,
     *         dayShort: string,
     *         dayNumber: int,
     *         monthShort: string,
     *         fullLabel: string,
     *         availableTurns: int,
     *         nextQueueNumber: int|null,
     *         shiftLabel: string,
     *         defaultSlotId: int|null,
     *         slots: list<array<string, mixed>>
     *     }>
     * }
     */
    public function getRescheduleOptions(AppointmentBooking $booking, ?string $month = null): array;

    public function rescheduleBooking(
        AppointmentBooking $booking,
        User $actor,
        string $targetDate,
        ?int $targetSlotId = null,
        bool $enforce24HourWindow = true,
    ): AppointmentBooking;

    public function expireUnconfirmedBookings(): int;

    /**
     * Expire past-date bookings in any active (non-finalized) status.
     *
     * @param  list<int>|null  $patientUserIds
     */
    public function expireUnprogressedPastBookings(?array $patientUserIds = null, string $source = 'system_scheduler'): int;
}
