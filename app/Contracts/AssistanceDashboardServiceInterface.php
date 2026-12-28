<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\User;

interface AssistanceDashboardServiceInterface
{
    /**
     * @return array{
     *     pending_confirmation: int,
     *     to_check: int,
     *     preconsultation: int,
     *     cancelled: int,
     *     rescheduled: int,
     *     in_consultation: int,
     *     completed: int
     * }
     */
    public function getStageCounts(User $actor, string $date): array;

    /**
     * @return array{
     *     bookings: list<array<string, mixed>>,
     *     kpis: array{
     *         pendingCheckins: int,
     *         inWaitingOrPreconsultation: int,
     *         inConsultation: int,
     *         checkedInWithOrder: int,
     *         checkedInTotal: int,
     *         checkedInWithoutOrder: int,
     *         confirmedTotal: int,
     *         totalActiveDay: int,
     *         availableRooms: int,
     *         totalRooms: int
     *     },
     *     stageCounts: array{
     *         pending_confirmation: int,
     *         to_check: int,
     *         preconsultation: int,
     *         cancelled: int,
     *         rescheduled: int,
     *         in_consultation: int,
     *         completed: int
     *     },
     *     activeStage: string|null,
     *     selectedDate: string,
     *     facilityContext: array{
     *         healthCenterName: string|null,
     *         branchName: string|null
     *     }
     * }
     */
    public function getDashboardPayload(User $actor, string $date, ?string $stage = null): array;

    /**
     * @return array{
     *     clinicToday: string,
     *     clinicTodayFormatted: string,
     *     clinicTodayWeekdayFormatted: string,
     *     facilityContext: array{
     *         healthCenterName: string|null,
     *         branchName: string|null
     *     },
     *     kpis: array{
     *         todayTotal: int,
     *         confirmedToday: int,
     *         pendingArrivalToday: int,
     *         onlinePendingCount: int,
     *         assignedTurns: int,
     *         pendingProfileDataCount: int,
     *         attendees: int,
     *         completedPatients: int
     *     },
     *     agendaBookings: list<array<string, mixed>>,
     *     onlinePendingBookings: list<array<string, mixed>>,
     *     historyBookings: list<array<string, mixed>>,
     *     doctorOptions: list<array{id: int, name: string, specialtyName: string|null}>,
     *     recentPatients: list<array{
     *         id: int,
     *         shortName: string,
     *         fullName: string,
     *         photoUrl: string|null,
     *         documentId: string|null,
     *         gender: string|null,
     *         genderLabel: string|null,
     *         ageLabel: string|null,
     *         status: string|null,
     *         statusLabel: string|null,
     *         registeredDateLabel: string|null,
     *         registeredRelative: string|null,
     *         profileCompletion: int,
     *         missingFields: list<string>,
     *         totalProfileFields: int
     *     }>
     * }
     */
    public function getHomeSummary(User $actor): array;

    public function arriveAndAssignTurn(AppointmentBooking $booking, User $actor): AppointmentBooking;

    public function updateArrivalOrder(AppointmentBooking $booking, User $actor, ?int $arrivalOrder): AppointmentBooking;

    public function toggleCheckIn(AppointmentBooking $booking, User $actor, bool $checkedIn): AppointmentBooking;

    public function confirmBooking(AppointmentBooking $booking, User $actor): AppointmentBooking;

    public function sendToPreconsultation(AppointmentBooking $booking, User $actor): AppointmentBooking;

    public function callPatient(AppointmentBooking $booking, User $actor): AppointmentBooking;

    public function markDeferred(AppointmentBooking $booking, User $actor): AppointmentBooking;

    public function cancelBooking(AppointmentBooking $booking, User $actor, string $reason): AppointmentBooking;

    /**
     * @return array<string, mixed>
     */
    public function getBookingDetails(AppointmentBooking $booking, User $actor): array;

    /**
     * @return array{
     *     canReschedule: bool,
     *     reason: string|null,
     *     booking: array{
     *         id: int,
     *         code: string,
     *         patientName: string,
     *         healthCenterId: int|null,
     *         healthCenterName: string|null,
     *         ambulatoryId: int|null,
     *         branchName: string|null,
     *         medicalSpecialtyId: int|null,
     *         specialtyName: string|null,
     *         doctorId: int|null,
     *         doctorName: string|null,
     *         appointmentDate: string|null,
     *         appointmentTime: string|null,
     *         appointmentModality: string
     *     },
     *     branches: list<array{
     *         id: int,
     *         name: string,
     *         doctors: list<array{
     *             id: int,
     *             name: string
     *         }>
     *     }>
     * }
     */
    public function getRescheduleOptions(AppointmentBooking $booking, User $actor): array;

    /**
     * @return array{
     *     days: list<array{
     *         dateIso: string,
     *         dayShort: string,
     *         dayNumber: int,
     *         monthShort: string,
     *         fullLabel: string,
     *         availableSpots: int,
     *         slots: list<array{
     *             slotId: int,
     *             startTime: string,
     *             endTime: string,
     *             formattedTime: string,
     *             consultingRoom: string|null,
     *             queueNumber: int|null
     *         }>
     *     }>
     * }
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
}
