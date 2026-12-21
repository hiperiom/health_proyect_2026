<?php

declare(strict_types=1);

namespace App\Services\DigitalQueue;

use App\Contracts\DigitalQueueServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Models\AppointmentBooking;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DigitalQueueService implements DigitalQueueServiceInterface
{
    /**
     * @var list<string>
     */
    private const ACTIVE_QUEUE_STATUSES = [
        AppointmentBookingStatus::Confirmed->value,
        AppointmentBookingStatus::WaitingAttention->value,
        AppointmentBookingStatus::Preconsultation->value,
        AppointmentBookingStatus::ReadyForConsultation->value,
    ];

    /**
     * @var list<string>
     */
    private const HISTORY_TERMINAL_OR_ACTIVE_STATUSES = [
        AppointmentBookingStatus::InConsultation->value,
        AppointmentBookingStatus::Completed->value,
        AppointmentBookingStatus::NoShow->value,
    ];

    public function getBoardState(User $actor, ?string $date = null): array
    {
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $resolvedDate = $date !== null && trim($date) !== ''
            ? trim($date)
            : CarbonImmutable::now($clinicTimezone)->toDateString();

        $actor->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);

        $query = AppointmentBooking::query()
            ->whereDate('appointment_date', $resolvedDate)
            ->whereNotNull('arrival_order')
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->with([
                'patient:id,name',
                'patient.usersProfile:id,user_id,first_name,last_name',
                'doctor.user:id,name',
                'specialty:id,name',
                'appointmentSlot.facilitySpace.floor:id,name',
                'appointmentSlot.consultingRoom:id,name,code',
                'healthCenter:id,name',
                'ambulatory:id,name',
            ])
            ->orderBy('arrival_order')
            ->orderBy('id');

        $this->applyFacilityScope($query, $actor);

        /** @var Collection<int, AppointmentBooking> $bookings */
        $bookings = $query->get();

        $now = CarbonImmutable::now($clinicTimezone);

        /** @var AppointmentBooking|null $activeBooking */
        $activeBooking = $bookings
            ->filter(static function (AppointmentBooking $booking): bool {
                if (
                    $booking->called_at === null
                    || ! in_array((string) $booking->status, self::ACTIVE_QUEUE_STATUSES, true)
                ) {
                    return false;
                }

                return $booking->deferred_at === null || $booking->called_at->gt($booking->deferred_at);
            })
            ->sortByDesc(static fn (AppointmentBooking $booking): string => sprintf(
                '%012d-%012d',
                $booking->called_at?->getTimestamp() ?? 0,
                (int) $booking->id,
            ))
            ->first();

        $activeId = $activeBooking?->id;

        $waitingBookings = $bookings
            ->filter(static fn (AppointmentBooking $booking): bool => $booking->id !== $activeId
                && in_array((string) $booking->status, self::ACTIVE_QUEUE_STATUSES, true))
            ->sortBy(static fn (AppointmentBooking $booking): string => sprintf(
                '%06d-%012d',
                (int) $booking->arrival_order,
                (int) $booking->id,
            ))
            ->values();

        $historyBookings = $bookings
            ->filter(static fn (AppointmentBooking $booking): bool => $booking->called_at !== null
                || $booking->deferred_at !== null
                || in_array((string) $booking->status, self::HISTORY_TERMINAL_OR_ACTIVE_STATUSES, true))
            ->sortByDesc(static function (AppointmentBooking $booking): string {
                $activityTimestamps = array_filter([
                    $booking->called_at?->getTimestamp(),
                    $booking->deferred_at?->getTimestamp(),
                ]);
                $primaryTimestamp = $activityTimestamps !== []
                    ? max($activityTimestamps)
                    : ($booking->updated_at?->getTimestamp() ?? 0);

                return sprintf('%012d-%012d', $primaryTimestamp, (int) $booking->id);
            })
            ->take(6)
            ->values();

        $activeTicket = $activeBooking !== null
            ? $this->mapBookingToTicket($activeBooking, $clinicTimezone, $now)
            : null;

        $waitingQueue = $waitingBookings
            ->map(fn (AppointmentBooking $booking): array => $this->mapBookingToTicket($booking, $clinicTimezone, $now))
            ->values()
            ->all();

        $recentHistory = $historyBookings
            ->map(fn (AppointmentBooking $booking): array => $this->mapBookingToTicket($booking, $clinicTimezone, $now))
            ->values()
            ->all();

        $deferredCount = $waitingBookings
            ->filter(static fn (AppointmentBooking $booking): bool => $booking->deferred_at !== null)
            ->count();

        $averageWaitMinutes = $waitingQueue !== []
            ? (int) round(array_sum(array_column($waitingQueue, 'waitMinutes')) / count($waitingQueue))
            : 0;

        $completedTodayQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', $resolvedDate)
            ->where('status', AppointmentBookingStatus::Completed->value);
        $this->applyFacilityScope($completedTodayQuery, $actor);
        $attendedTodayCount = $completedTodayQuery->count();

        $availableSpecialties = $bookings
            ->map(static fn (AppointmentBooking $booking): string => $booking->specialty?->name ?? $booking->specialty_name ?? 'Consulta')
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            'activeTicket' => $activeTicket,
            'waitingQueue' => $waitingQueue,
            'recentHistory' => $recentHistory,
            'stats' => [
                'waitingCount' => count($waitingQueue),
                'deferredCount' => $deferredCount,
                'averageWaitMinutes' => $averageWaitMinutes,
                'attendedTodayCount' => $attendedTodayCount,
            ],
            'availableSpecialties' => $availableSpecialties,
            'facilityContext' => [
                'healthCenterName' => $actor->activeHealthCenter?->name,
                'branchName' => $actor->activeAmbulatory?->name,
            ],
            'selectedDate' => $resolvedDate,
            'serverTimestamp' => now()->toIso8601String(),
        ];
    }

    public function resolveStreamChannel(User $actor): string
    {
        $activeRole = $actor->activeRole ?? $actor->primaryRole();
        if ($activeRole?->slug === Role::SUPERUSER_SLUG || $actor->active_health_center_id === null) {
            return 'digital-queue:all';
        }

        return "digital-queue:center:{$actor->active_health_center_id}";
    }

    /**
     * @param  Builder<AppointmentBooking>  $query
     */
    private function applyFacilityScope(Builder $query, User $actor): void
    {
        $activeRole = $actor->activeRole ?? $actor->primaryRole();
        if ($activeRole?->slug === Role::SUPERUSER_SLUG) {
            return;
        }

        if ($actor->active_health_center_id !== null) {
            $query->where('health_center_id', $actor->active_health_center_id);
        }

        if ($actor->active_ambulatory_id !== null) {
            $query->where('ambulatory_id', $actor->active_ambulatory_id);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function mapBookingToTicket(
        AppointmentBooking $booking,
        string $clinicTimezone,
        CarbonImmutable $now,
    ): array {
        $statusEnum = $booking->statusEnum();
        $turnoNumber = (int) $booking->arrival_order;
        $callCount = (int) ($booking->call_count ?? 0);
        $calledAtLocal = $booking->called_at !== null
            ? CarbonImmutable::parse($booking->called_at)->setTimezone($clinicTimezone)
            : null;
        $referenceTime = $booking->checked_in_at !== null
            ? CarbonImmutable::parse($booking->checked_in_at)->setTimezone($clinicTimezone)
            : ($booking->created_at !== null
                ? CarbonImmutable::parse($booking->created_at)->setTimezone($clinicTimezone)
                : $now);

        $waitMinutes = max(0, (int) $referenceTime->diffInMinutes($now, false));

        $roomLabel = $booking->appointmentSlot?->facilitySpace?->name
            ?? $booking->appointmentSlot?->consultingRoom?->name
            ?? $booking->appointmentSlot?->consulting_room
            ?? 'Consultorio por asignar';

        $floorLabel = $booking->appointmentSlot?->facilitySpace?->floor?->name
            ?? $booking->ambulatory?->name
            ?? $booking->outpatient_location
            ?? 'Área ambulatoria';

        $issuedTime = $booking->appointment_time !== null
            ? CarbonImmutable::createFromFormat('H:i', substr(trim((string) $booking->appointment_time), 0, 5))
            : null;

        $callVersion = sprintf(
            '%d:%d:%d',
            (int) $booking->id,
            $callCount,
            $booking->called_at?->getTimestamp() ?? 0,
        );

        return [
            'id' => (int) $booking->id,
            'bookingCode' => (string) $booking->code,
            'turnoNumber' => $turnoNumber,
            'code' => "Turno #{$turnoNumber}",
            'initials' => $this->formatMaskedInitials($booking),
            'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name ?? 'Consulta',
            'doctorName' => $booking->doctor?->user?->name ?? $booking->doctor_name ?? 'Médico por asignar',
            'roomLabel' => $roomLabel,
            'floorLabel' => $floorLabel,
            'status' => $statusEnum->value,
            'statusLabel' => $statusEnum->label(),
            'isDeferred' => $booking->deferred_at !== null,
            'deferredCount' => (int) ($booking->deferred_count ?? 0),
            'callCount' => $callCount,
            'recallCount' => max(0, $callCount - 1),
            'calledAtIso' => $booking->called_at?->toIso8601String(),
            'calledAtFormatted' => $calledAtLocal?->format('h:i A'),
            'issuedAtFormatted' => $issuedTime !== false && $issuedTime !== null
                ? $issuedTime->format('h:i A')
                : '--:--',
            'waitMinutes' => $waitMinutes,
            'callVersion' => $callVersion,
        ];
    }

    private function formatMaskedInitials(AppointmentBooking $booking): string
    {
        $profile = $booking->patient?->usersProfile?->first();
        $firstParts = [];
        $lastParts = [];

        if ($profile !== null) {
            if (is_string($profile->first_name) && trim($profile->first_name) !== '') {
                $firstParts = preg_split('/\s+/', trim($profile->first_name)) ?: [];
            }
            if (is_string($profile->last_name) && trim($profile->last_name) !== '') {
                $lastParts = preg_split('/\s+/', trim($profile->last_name)) ?: [];
            }
        }

        if ($firstParts === [] && $lastParts === []) {
            $rawName = trim((string) ($booking->patient?->name ?? ''));
            $tokens = $rawName !== '' ? (preg_split('/\s+/', $rawName) ?: []) : [];
            if ($tokens === []) {
                return 'P. N.';
            }
            if (count($tokens) === 1) {
                return mb_strtoupper(mb_substr($tokens[0], 0, 1)).'.';
            }
            $last = array_pop($tokens);
            $firstInitials = array_map(
                static fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)).'.',
                array_slice($tokens, 0, 2),
            );
            $lastAbbr = mb_strtoupper(mb_substr($last, 0, 1)).mb_strtolower(mb_substr($last, 1, 1)).'.';

            return implode(' ', array_merge($firstInitials, [$lastAbbr]));
        }

        $segments = [];
        foreach (array_slice($firstParts, 0, 2) as $word) {
            $segments[] = mb_strtoupper(mb_substr($word, 0, 1)).'.';
        }
        if ($lastParts !== []) {
            $last = $lastParts[0];
            $segments[] = mb_strtoupper(mb_substr($last, 0, 1)).mb_strtolower(mb_substr($last, 1, 1)).'.';
        }

        return implode(' ', $segments);
    }
}
