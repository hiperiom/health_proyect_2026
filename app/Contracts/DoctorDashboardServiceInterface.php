<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\AppointmentBookingStatus;
use App\Models\AppointmentBooking;
use App\Models\TelemedicineSession;
use App\Models\User;

interface DoctorDashboardServiceInterface
{
    /**
     * @return array<string, mixed>
     */
    public function getHomeDashboardPayload(
        User $actor,
        ?string $date = null,
        ?string $month = null,
        string $historyRange = '7d',
    ): array;

    public function updateBookingStatus(
        AppointmentBooking $booking,
        User $actor,
        AppointmentBookingStatus $targetStatus,
        ?string $notes = null,
    ): AppointmentBooking;

    public function cancelBooking(
        AppointmentBooking $booking,
        User $actor,
        string $reason,
    ): AppointmentBooking;

    /**
     * @return array<string, mixed>
     */
    public function getRescheduleOptions(AppointmentBooking $booking, User $actor): array;

    /**
     * @return array<string, mixed>
     */
    public function getRescheduleAvailability(
        AppointmentBooking $booking,
        User $actor,
        int $ambulatoryId,
        int $doctorId,
        ?string $month = null,
    ): array;

    public function rescheduleBooking(
        AppointmentBooking $booking,
        User $actor,
        int $ambulatoryId,
        int $doctorId,
        string $targetDate,
        ?int $targetSlotId = null,
        ?string $targetTime = null,
    ): AppointmentBooking;

    public function openVideoRoom(AppointmentBooking $booking, User $actor): TelemedicineSession;

    public function openConsultation(AppointmentBooking $booking, User $actor): AppointmentBooking;

    /**
     * @return array<string, mixed>
     */
    public function getBookingDetails(AppointmentBooking $booking, User $actor): array;
}
