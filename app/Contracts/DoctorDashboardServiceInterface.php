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
     * @return array{
     *     clinicToday: string,
     *     selectedDate: string,
     *     selectedDateFormatted: string,
     *     selectedDateWeekdayFormatted: string,
     *     facilityContext: array{
     *         healthCenterName: string|null,
     *         branchName: string|null,
     *         doctorName: string|null,
     *         hasDoctorProfile: bool
     *     },
     *     kpis: array{
     *         todayTotal: int,
     *         inPersonToday: int,
     *         videoToday: int,
     *         inConsultationCount: int,
     *         readyForConsultationCount: int,
     *         consultationTabCount: int,
     *         pendingManagementCount: int,
     *         pendingConfirmationCount: int,
     *         preconsultationCount: int,
     *         completedToday: int
     *     },
     *     consultationBookings: list<array<string, mixed>>,
     *     managementBookings: list<array<string, mixed>>,
     *     historyBookings: list<array<string, mixed>>
     * }
     */
    public function getDashboardPayload(User $actor, ?string $date = null): array;

    public function updateBookingStatus(
        AppointmentBooking $booking,
        User $actor,
        AppointmentBookingStatus $targetStatus,
        ?string $notes = null,
    ): AppointmentBooking;

    public function openVideoRoom(AppointmentBooking $booking, User $actor): TelemedicineSession;

    public function openConsultation(AppointmentBooking $booking, User $actor): AppointmentBooking;

    /**
     * @return array<string, mixed>
     */
    public function getBookingDetails(AppointmentBooking $booking, User $actor): array;
}
