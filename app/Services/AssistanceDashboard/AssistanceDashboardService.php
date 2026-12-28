<?php

declare(strict_types=1);

namespace App\Services\AssistanceDashboard;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\AppointmentNotificationServiceInterface;
use App\Contracts\AssistanceDashboardServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\AppointmentNotificationEvent;
use App\Enums\RelativeManagementMode;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Enums\SpaceOperationalStatus;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\AppointmentSchedule;
use App\Models\AppointmentSlot;
use App\Models\Doctor;
use App\Models\FacilitySpace;
use App\Models\NonWorkingDay;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AssistanceDashboardService implements AssistanceDashboardServiceInterface
{
    public const STAGE_PENDING_CONFIRMATION = 'pending_confirmation';

    public const STAGE_TO_CHECK = 'to_check';

    public const STAGE_PRECONSULTATION = 'preconsultation';

    public const STAGE_CANCELLED = 'cancelled';

    public const STAGE_RESCHEDULED = 'rescheduled';

    public const STAGE_IN_CONSULTATION = 'in_consultation';

    public const STAGE_COMPLETED = 'completed';

    /**
     * @var list<string>
     */
    public const VALID_STAGES = [
        self::STAGE_PENDING_CONFIRMATION,
        self::STAGE_TO_CHECK,
        self::STAGE_PRECONSULTATION,
        self::STAGE_CANCELLED,
        self::STAGE_RESCHEDULED,
        self::STAGE_IN_CONSULTATION,
        self::STAGE_COMPLETED,
    ];

    private const DEFAULT_DAILY_CAPACITY = 4;

    /**
     * @var list<AppointmentBookingStatus>
     */
    private const TO_CHECK_STATUSES = [
        AppointmentBookingStatus::Confirmed,
        AppointmentBookingStatus::WaitingAttention,
    ];

    /**
     * @var list<AppointmentBookingStatus>
     */
    private const CALLABLE_STATUSES = [
        AppointmentBookingStatus::Confirmed,
        AppointmentBookingStatus::WaitingAttention,
        AppointmentBookingStatus::Preconsultation,
        AppointmentBookingStatus::ReadyForConsultation,
    ];

    public function __construct(
        protected AppointmentLifecycleServiceInterface $lifecycleService,
        protected AppointmentNotificationServiceInterface $appointmentNotifications,
        protected AppointmentBookingAuditServiceInterface $bookingAudit,
    ) {}

    public function getStageCounts(User $actor, string $date): array
    {
        $baseQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', $date);

        $this->applyFacilityScope($baseQuery, $actor);

        $row = $baseQuery
            ->selectRaw(
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS pending_confirmation, '.
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS to_check, '.
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS preconsultation, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS in_consultation, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed',
                [
                    'pending',
                    AppointmentBookingStatus::PendingConfirmation->value,
                    AppointmentBookingStatus::Confirmed->value,
                    AppointmentBookingStatus::WaitingAttention->value,
                    AppointmentBookingStatus::Preconsultation->value,
                    AppointmentBookingStatus::ReadyForConsultation->value,
                    AppointmentBookingStatus::InConsultation->value,
                    AppointmentBookingStatus::Completed->value,
                ],
            )
            ->first();

        $rescheduledCount = $this->buildRescheduledDayQuery($actor, $date)->count();
        $cancelledCount = $this->buildCancelledDayQuery($actor, $date)->count();

        return [
            self::STAGE_PENDING_CONFIRMATION => (int) ($row->pending_confirmation ?? 0),
            self::STAGE_TO_CHECK => (int) ($row->to_check ?? 0),
            self::STAGE_PRECONSULTATION => (int) ($row->preconsultation ?? 0),
            self::STAGE_CANCELLED => $cancelledCount,
            self::STAGE_RESCHEDULED => $rescheduledCount,
            self::STAGE_IN_CONSULTATION => (int) ($row->in_consultation ?? 0),
            self::STAGE_COMPLETED => (int) ($row->completed ?? 0),
        ];
    }

    public function getDashboardPayload(User $actor, string $date, ?string $stage = null): array
    {
        $normalizedStage = ($stage !== null && in_array($stage, self::VALID_STAGES, true))
            ? $stage
            : null;

        $actor->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);

        $allDayQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', $date)
            ->with($this->dashboardCardRelations())
            ->orderBy('appointment_time')
            ->orderBy('id');

        $this->applyFacilityScope($allDayQuery, $actor);

        /** @var Collection<int, AppointmentBooking> $allDayBookings */
        $allDayBookings = $allDayQuery->get();

        $stageCounts = $this->computeStageCountsFromCollection($allDayBookings);
        $kpis = $this->computeKpis($actor, $date, $allDayBookings);

        $dailyCapacityMap = $this->resolveDailyCapacityMap($allDayBookings, $date);
        $takenOrdersByGroup = $this->buildTakenOrdersByGroup($allDayBookings);

        if ($normalizedStage === self::STAGE_RESCHEDULED) {
            /** @var Collection<int, AppointmentBooking> $filteredBookings */
            $filteredBookings = $this->buildRescheduledDayQuery($actor, $date)
                ->with($this->dashboardCardRelations())
                ->orderByDesc('rescheduled_at')
                ->orderByDesc('id')
                ->get();

            $stageCounts[self::STAGE_RESCHEDULED] = $filteredBookings->count();
            $stageCounts[self::STAGE_CANCELLED] = $this->buildCancelledDayQuery($actor, $date)->count();
        } elseif ($normalizedStage === self::STAGE_CANCELLED) {
            /** @var Collection<int, AppointmentBooking> $filteredBookings */
            $filteredBookings = $this->buildCancelledDayQuery($actor, $date)
                ->with($this->dashboardCardRelations())
                ->orderByDesc('cancelled_at')
                ->orderByDesc('id')
                ->get();

            $stageCounts[self::STAGE_CANCELLED] = $filteredBookings->count();
            $stageCounts[self::STAGE_RESCHEDULED] = $this->buildRescheduledDayQuery($actor, $date)->count();
        } else {
            $stageCounts[self::STAGE_RESCHEDULED] = $this->buildRescheduledDayQuery($actor, $date)->count();
            $stageCounts[self::STAGE_CANCELLED] = $this->buildCancelledDayQuery($actor, $date)->count();

            $filteredBookings = $normalizedStage === null
                ? $allDayBookings
                : $allDayBookings->filter(fn (AppointmentBooking $booking): bool => $this->matchesStage($booking, $normalizedStage))->values();
        }

        $bookingItems = $filteredBookings
            ->map(fn (AppointmentBooking $booking): array => $this->mapBookingToCard($booking, $dailyCapacityMap, $takenOrdersByGroup))
            ->values()
            ->all();

        return [
            'bookings' => $bookingItems,
            'kpis' => $kpis,
            'stageCounts' => $stageCounts,
            'activeStage' => $normalizedStage,
            'selectedDate' => $date,
            'clinicToday' => CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))->toDateString(),
            'facilityContext' => [
                'healthCenterName' => $actor->activeHealthCenter?->name,
                'branchName' => $actor->activeAmbulatory?->name,
            ],
        ];
    }

    public function getHomeSummary(User $actor): array
    {
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $clinicNow = CarbonImmutable::now($clinicTimezone);
        $clinicToday = $clinicNow->toDateString();
        $actor->loadMissing(['activeHealthCenter:id,name', 'activeAmbulatory:id,name']);

        $weekdayRaw = $clinicNow->locale('es')->translatedFormat('D');
        $weekdayFormatted = ucfirst(rtrim($weekdayRaw, '.')).'. '.$clinicNow->format('d/m/Y');

        $todayQuery = AppointmentBooking::query()
            ->whereDate('appointment_date', $clinicToday)
            ->with($this->layeredHomeRelations())
            ->orderBy('appointment_time')
            ->orderBy('id');

        $this->applyFacilityScope($todayQuery, $actor);

        /** @var Collection<int, AppointmentBooking> $todayBookings */
        $todayBookings = $todayQuery->get();

        $agendaStatuses = [
            AppointmentBookingStatus::Confirmed->value,
            AppointmentBookingStatus::WaitingAttention->value,
            AppointmentBookingStatus::Preconsultation->value,
            AppointmentBookingStatus::ReadyForConsultation->value,
            AppointmentBookingStatus::InConsultation->value,
            AppointmentBookingStatus::Completed->value,
        ];

        /** @var Collection<int, AppointmentBooking> $agendaBookingsRaw */
        $agendaBookingsRaw = $todayBookings
            ->filter(fn (AppointmentBooking $booking): bool => in_array($booking->statusEnum()->value, $agendaStatuses, true))
            ->sortBy(function (AppointmentBooking $booking): array {
                $hasTurn = $booking->arrival_order !== null;

                return [
                    $hasTurn ? 0 : 1,
                    $hasTurn ? (int) $booking->arrival_order : PHP_INT_MAX,
                    (string) ($booking->appointment_time ?? '99:99'),
                    $booking->id,
                ];
            })
            ->values();

        $onlinePendingBaseQuery = AppointmentBooking::query()
            ->whereIn('status', ['pending', AppointmentBookingStatus::PendingConfirmation->value])
            ->whereDate('appointment_date', '>=', $clinicToday);

        $this->applyFacilityScope($onlinePendingBaseQuery, $actor);

        $onlinePendingCount = (clone $onlinePendingBaseQuery)->count();

        /** @var Collection<int, AppointmentBooking> $onlinePendingRaw */
        $onlinePendingRaw = (clone $onlinePendingBaseQuery)
            ->with($this->layeredHomeRelations())
            ->orderBy('appointment_date')
            ->orderBy('appointment_time')
            ->orderBy('id')
            ->limit(60)
            ->get();

        /** @var Collection<int, AppointmentBooking> $rescheduledTodayRaw */
        $rescheduledTodayRaw = $this->buildRescheduledDayQuery($actor, $clinicToday)
            ->with($this->layeredHomeRelations())
            ->orderByDesc('rescheduled_at')
            ->orderByDesc('id')
            ->get();

        /** @var Collection<int, AppointmentBooking> $cancelledTodayRaw */
        $cancelledTodayRaw = $this->buildCancelledDayQuery($actor, $clinicToday)
            ->with($this->layeredHomeRelations())
            ->orderByDesc('cancelled_at')
            ->orderByDesc('id')
            ->get();

        /** @var Collection<int, AppointmentBooking> $completedTodayRaw */
        $completedTodayRaw = $todayBookings
            ->filter(fn (AppointmentBooking $booking): bool => $booking->statusEnum() === AppointmentBookingStatus::Completed)
            ->values();

        $historyEntries = collect()
            ->concat($cancelledTodayRaw->map(fn (AppointmentBooking $booking): array => [
                'booking' => $booking,
                'category' => 'cancelled',
                'label' => 'Cancelada',
                'timestamp' => $booking->cancelled_at ?? $booking->updated_at,
            ]))
            ->concat($rescheduledTodayRaw->map(fn (AppointmentBooking $booking): array => [
                'booking' => $booking,
                'category' => 'rescheduled',
                'label' => 'Reprogramada',
                'timestamp' => $booking->rescheduled_at ?? $booking->updated_at,
            ]))
            ->concat($completedTodayRaw->map(fn (AppointmentBooking $booking): array => [
                'booking' => $booking,
                'category' => 'completed',
                'label' => 'Finalizada',
                'timestamp' => $booking->updated_at ?? $booking->appointment_date,
            ]))
            ->unique(fn (array $entry): int => $entry['booking']->id)
            ->sortByDesc(fn (array $entry): int => $entry['timestamp'] instanceof CarbonInterface
                ? $entry['timestamp']->getTimestamp()
                : 0)
            ->values();

        /** @var Collection<int, AppointmentBooking> $allLayeredBookings */
        $allLayeredBookings = collect()
            ->concat($agendaBookingsRaw)
            ->concat($onlinePendingRaw)
            ->concat($historyEntries->pluck('booking'))
            ->unique('id')
            ->values();

        $dailyCapacityMap = $this->resolveDailyCapacityMap($agendaBookingsRaw, $clinicToday);
        $takenOrdersByGroup = $this->buildTakenOrdersByGroup($agendaBookingsRaw);

        $representativeMap = $this->buildRepresentativeMap($allLayeredBookings);
        $nonWorkingDays = $this->loadRelevantNonWorkingDays($onlinePendingRaw);

        $agendaBookings = $agendaBookingsRaw
            ->map(fn (AppointmentBooking $booking): array => $this->mapLayeredHomeBooking(
                booking: $booking,
                dailyCapacityMap: $dailyCapacityMap,
                takenOrdersByGroup: $takenOrdersByGroup,
                representativeMap: $representativeMap,
                clinicNow: $clinicNow,
                clinicTimezone: $clinicTimezone,
            ))
            ->values()
            ->all();

        $onlinePendingBookings = $onlinePendingRaw
            ->map(fn (AppointmentBooking $booking): array => $this->mapLayeredHomeBooking(
                booking: $booking,
                dailyCapacityMap: $dailyCapacityMap,
                takenOrdersByGroup: $takenOrdersByGroup,
                representativeMap: $representativeMap,
                clinicNow: $clinicNow,
                clinicTimezone: $clinicTimezone,
                doctorUnavailability: $this->resolveDoctorUnavailability($booking, $nonWorkingDays),
            ))
            ->values()
            ->all();

        $historyBookings = $historyEntries
            ->map(function (array $entry) use (
                $dailyCapacityMap,
                $takenOrdersByGroup,
                $representativeMap,
                $clinicNow,
                $clinicTimezone,
            ): array {
                /** @var AppointmentBooking $booking */
                $booking = $entry['booking'];
                $eventTimestamp = $entry['timestamp'];

                return $this->mapLayeredHomeBooking(
                    booking: $booking,
                    dailyCapacityMap: $dailyCapacityMap,
                    takenOrdersByGroup: $takenOrdersByGroup,
                    representativeMap: $representativeMap,
                    clinicNow: $clinicNow,
                    clinicTimezone: $clinicTimezone,
                    historyCategory: $entry['category'],
                    historyEventLabel: $entry['label'],
                    historyEventDateFormatted: $eventTimestamp instanceof CarbonInterface
                        ? CarbonImmutable::instance($eventTimestamp)->setTimezone($clinicTimezone)->format('d/m/Y h:i A')
                        : null,
                );
            })
            ->values()
            ->all();

        $todayTotal = count($agendaBookings);
        $assignedTurns = 0;
        $pendingArrivalToday = 0;
        $attendees = 0;
        $completedPatients = 0;
        $incompletePatientIds = [];

        foreach ($agendaBookingsRaw as $booking) {
            if ($booking->arrival_order !== null) {
                $assignedTurns++;
            } else {
                $pendingArrivalToday++;
            }

            if ($booking->checked_in_at !== null) {
                $attendees++;
            }

            if ($booking->statusEnum() === AppointmentBookingStatus::Completed) {
                $completedPatients++;
            }
        }

        foreach ($agendaBookings as $card) {
            if (($card['profileCompletion'] ?? 0) < 100 && isset($card['patientUserId'])) {
                $incompletePatientIds[(int) $card['patientUserId']] = true;
            }
        }

        $doctorOptions = collect()
            ->concat($agendaBookings)
            ->concat($onlinePendingBookings)
            ->concat($historyBookings)
            ->filter(fn (array $card): bool => $card['doctorId'] !== null)
            ->unique('doctorId')
            ->map(fn (array $card): array => [
                'id' => (int) $card['doctorId'],
                'name' => (string) $card['doctorName'],
                'specialtyName' => $card['specialtyName'] ?? null,
            ])
            ->sortBy('name')
            ->values()
            ->all();

        $recentPatients = User::query()
            ->whereHas('roles', fn (Builder $query) => $query->where('slug', 'paciente'))
            ->with([
                'usersProfile' => fn ($query) => $query->limit(1),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(function (User $patient) use ($clinicTimezone, $clinicToday): array {
                /** @var UsersProfile|null $profile */
                $profile = $patient->usersProfile->first();
                $shortName = $this->formatShortPersonName($profile, $patient->name);

                $documentId = null;
                if ($profile !== null && $profile->dni !== null && trim($profile->dni) !== '') {
                    $nationality = $profile->nacionality?->value ?? 'V';
                    $documentId = trim("{$nationality}-".trim($profile->dni), '-');
                }

                $registeredDateLabel = null;
                if ($patient->created_at !== null) {
                    $createdLocal = CarbonImmutable::instance($patient->created_at)->setTimezone($clinicTimezone);
                    $registeredDateLabel = $createdLocal->toDateString() === $clinicToday
                        ? 'Hoy'
                        : $createdLocal->format('d/m/Y');
                }

                [$profileCompletion, $missingFields, $totalProfileFields] = $this->computeUserProfileCompletion($patient, $profile);

                return [
                    'id' => $patient->id,
                    'shortName' => $shortName !== '' ? $shortName : $patient->name,
                    'fullName' => $patient->name,
                    'photoUrl' => $profile?->photo_url,
                    'documentId' => $documentId,
                    'gender' => $profile?->gender?->value,
                    'genderLabel' => $profile?->gender?->label(),
                    'ageLabel' => $this->formatPatientAge($profile?->birth_date, $clinicTimezone),
                    'status' => $patient->status?->value,
                    'statusLabel' => $patient->status?->label(),
                    'registeredDateLabel' => $registeredDateLabel,
                    'registeredRelative' => $patient->created_at?->diffForHumans(),
                    'profileCompletion' => $profileCompletion,
                    'missingFields' => $missingFields,
                    'totalProfileFields' => $totalProfileFields,
                ];
            })
            ->values()
            ->all();

        return [
            'clinicToday' => $clinicToday,
            'clinicTodayFormatted' => $clinicNow->format('d/m/Y'),
            'clinicTodayWeekdayFormatted' => $weekdayFormatted,
            'facilityContext' => [
                'healthCenterName' => $actor->activeHealthCenter?->name,
                'branchName' => $actor->activeAmbulatory?->name,
            ],
            'kpis' => [
                'todayTotal' => $todayTotal,
                'confirmedToday' => $todayTotal,
                'pendingArrivalToday' => $pendingArrivalToday,
                'onlinePendingCount' => $onlinePendingCount,
                'assignedTurns' => $assignedTurns,
                'pendingProfileDataCount' => count($incompletePatientIds),
                'attendees' => $attendees,
                'completedPatients' => $completedPatients,
            ],
            'agendaBookings' => $agendaBookings,
            'onlinePendingBookings' => $onlinePendingBookings,
            'historyBookings' => $historyBookings,
            'doctorOptions' => $doctorOptions,
            'recentPatients' => $recentPatients,
        ];
    }

    public function arriveAndAssignTurn(AppointmentBooking $booking, User $actor): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'arrive_and_assign_turn');

        try {
            return DB::transaction(function () use ($booking, $actor): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->with('appointmentSlot.schedule')
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'arrive_and_assign_turn');

                $currentStatus = $locked->statusEnum();
                if (! in_array($currentStatus, self::TO_CHECK_STATUSES, true)) {
                    throw ValidationException::withMessages([
                        'status' => "No se puede registrar llegada para una cita en estado «{$currentStatus->label()}».",
                    ]);
                }

                if ($locked->arrival_order !== null) {
                    throw ValidationException::withMessages([
                        'arrival_order' => "El turno #{$locked->arrival_order} ya fue asignado a este paciente.",
                    ]);
                }

                if ($locked->doctor_id === null || $locked->appointment_date === null) {
                    throw ValidationException::withMessages([
                        'arrival_order' => 'La cita debe tener un médico y fecha asignados para otorgar turno.',
                    ]);
                }

                $maxOrder = AppointmentBooking::query()
                    ->where('id', '!=', $locked->id)
                    ->where('doctor_id', $locked->doctor_id)
                    ->whereDate('appointment_date', $locked->appointment_date->toDateString())
                    ->whereNotIn('status', [
                        AppointmentBookingStatus::Cancelled->value,
                        AppointmentBookingStatus::Expired->value,
                    ])
                    ->whereNotNull('arrival_order')
                    ->lockForUpdate()
                    ->pluck('arrival_order')
                    ->max();

                $nextOrder = ((int) ($maxOrder ?? 0)) + 1;
                $slotHour = $locked->arrival_order_slot_hour
                    ?? AppointmentBooking::extractSlotHour($locked->appointment_time);
                $checkedInAt = $locked->checked_in_at ?? now();
                $previousCheckedInAt = $locked->checked_in_at?->toIso8601String();
                $nextStatus = $currentStatus === AppointmentBookingStatus::Confirmed
                    ? AppointmentBookingStatus::WaitingAttention->value
                    : $currentStatus->value;

                $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                    'checked_in_at' => $checkedInAt,
                    'checked_in_by_user_id' => $locked->checked_in_by_user_id ?? $actor->id,
                    'status' => $nextStatus,
                    'arrival_order' => $nextOrder,
                    'arrival_order_slot_hour' => $slotHour,
                ]));

                $this->bookingAudit->record(
                    booking: $locked,
                    eventType: 'arrived_and_turn_assigned',
                    actor: $actor,
                    fromStatus: $currentStatus->value,
                    toStatus: $nextStatus,
                    notes: "Llegada registrada y turno #{$nextOrder} asignado automáticamente.",
                    oldValues: [
                        'status' => $currentStatus->value,
                        'checked_in_at' => $previousCheckedInAt,
                        'arrival_order' => null,
                    ],
                    newValues: [
                        'status' => $nextStatus,
                        'checked_in_at' => $checkedInAt->toIso8601String(),
                        'arrival_order' => $nextOrder,
                    ],
                    metadata: [
                        'new_arrival_order' => $nextOrder,
                        'slot_hour' => $slotHour,
                    ],
                    source: 'assistance_dashboard',
                );

                return $locked->refresh();
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'arrive_and_assign_turn', $exception);
        } catch (UniqueConstraintViolationException) {
            $exception = ValidationException::withMessages([
                'arrival_order' => 'Otro paciente tomó el turno en este instante. Intenta nuevamente.',
            ]);
            $this->auditAndRethrowValidation($booking, $actor, 'arrive_and_assign_turn', $exception);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                $validation = ValidationException::withMessages([
                    'arrival_order' => 'Otro paciente tomó el turno en este instante. Intenta nuevamente.',
                ]);
                $this->auditAndRethrowValidation($booking, $actor, 'arrive_and_assign_turn', $validation);
            }

            throw $exception;
        }
    }

    public function updateArrivalOrder(AppointmentBooking $booking, User $actor, ?int $arrivalOrder): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'update_arrival_order');

        try {
            return DB::transaction(function () use ($booking, $actor, $arrivalOrder): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->with('appointmentSlot.schedule')
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'update_arrival_order');

                $currentStatus = $locked->statusEnum();
                if (! in_array($currentStatus, self::TO_CHECK_STATUSES, true)) {
                    throw ValidationException::withMessages([
                        'arrival_order' => "El turno solo puede editarse en el estado Por Chequear (estado actual: «{$currentStatus->label()}»).",
                    ]);
                }

                if ($locked->arrival_order !== null) {
                    throw ValidationException::withMessages([
                        'arrival_order' => "El turno #{$locked->arrival_order} ya fue asignado y no puede modificarse ni deshacerse.",
                    ]);
                }

                if ($arrivalOrder === null) {
                    throw ValidationException::withMessages([
                        'arrival_order' => 'Debe seleccionar un número de turno válido para asignar.',
                    ]);
                }

                $slotHour = $locked->arrival_order_slot_hour
                    ?? AppointmentBooking::extractSlotHour($locked->appointment_time);
                $previousOrder = $locked->arrival_order;

                if ($arrivalOrder !== null) {
                    $dailyCapacity = $this->resolveSingleBookingDailyCapacity($locked);

                    if ($arrivalOrder < 1 || $arrivalOrder > $dailyCapacity) {
                        throw ValidationException::withMessages([
                            'arrival_order' => "El turno debe estar entre 1 y {$dailyCapacity} según la agenda del médico para este día.",
                        ]);
                    }

                    if ($locked->doctor_id !== null && $locked->appointment_date !== null) {
                        $conflictExists = AppointmentBooking::query()
                            ->where('id', '!=', $locked->id)
                            ->where('doctor_id', $locked->doctor_id)
                            ->whereDate('appointment_date', $locked->appointment_date->toDateString())
                            ->where('arrival_order', $arrivalOrder)
                            ->whereNotIn('status', [
                                AppointmentBookingStatus::Cancelled->value,
                                AppointmentBookingStatus::Expired->value,
                            ])
                            ->lockForUpdate()
                            ->exists();

                        if ($conflictExists) {
                            throw ValidationException::withMessages([
                                'arrival_order' => "El turno #{$arrivalOrder} ya está asignado a otro paciente de este médico hoy.",
                            ]);
                        }
                    }
                }

                $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                    'arrival_order' => $arrivalOrder,
                    'arrival_order_slot_hour' => $slotHour,
                ]));

                $this->bookingAudit->record(
                    booking: $locked,
                    eventType: 'arrival_order_updated',
                    actor: $actor,
                    fromStatus: $currentStatus->value,
                    toStatus: $currentStatus->value,
                    notes: $arrivalOrder !== null
                        ? "Turno asignado: #{$arrivalOrder}."
                        : 'Turno liberado.',
                    oldValues: ['arrival_order' => $previousOrder],
                    newValues: ['arrival_order' => $arrivalOrder],
                    metadata: [
                        'previous_arrival_order' => $previousOrder,
                        'new_arrival_order' => $arrivalOrder,
                        'slot_hour' => $slotHour,
                    ],
                    source: 'assistance_dashboard',
                );

                return $locked->refresh();
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'update_arrival_order', $exception);
        } catch (UniqueConstraintViolationException) {
            $exception = ValidationException::withMessages([
                'arrival_order' => 'Este número de turno ya fue asignado a otro paciente de este médico hoy.',
            ]);
            $this->auditAndRethrowValidation($booking, $actor, 'update_arrival_order', $exception);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '23505'], true)) {
                $validation = ValidationException::withMessages([
                    'arrival_order' => 'Este número de turno ya fue asignado a otro paciente de este médico hoy.',
                ]);
                $this->auditAndRethrowValidation($booking, $actor, 'update_arrival_order', $validation);
            }

            throw $exception;
        }
    }

    public function toggleCheckIn(AppointmentBooking $booking, User $actor, bool $checkedIn): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'toggle_check_in');

        try {
            return DB::transaction(function () use ($booking, $actor, $checkedIn): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'toggle_check_in');

                $currentStatus = $locked->statusEnum();
                $allowedStatuses = [
                    AppointmentBookingStatus::Confirmed,
                    AppointmentBookingStatus::WaitingAttention,
                ];

                if (! in_array($currentStatus, $allowedStatuses, true)) {
                    throw ValidationException::withMessages([
                        'checked_in' => "No se puede modificar el chequeo de una cita en estado «{$currentStatus->label()}».",
                    ]);
                }

                $previousCheckedInAt = $locked->checked_in_at?->toIso8601String();

                if ($checkedIn) {
                    $nextStatus = $currentStatus === AppointmentBookingStatus::Confirmed
                        ? AppointmentBookingStatus::WaitingAttention->value
                        : $currentStatus->value;
                    $checkedInAt = $locked->checked_in_at ?? now();

                    $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                        'checked_in_at' => $checkedInAt,
                        'checked_in_by_user_id' => $actor->id,
                        'status' => $nextStatus,
                    ]));

                    $this->bookingAudit->record(
                        booking: $locked,
                        eventType: 'checked_in',
                        actor: $actor,
                        fromStatus: $currentStatus->value,
                        toStatus: $nextStatus,
                        notes: 'Paciente marcado como Chequeado en admisión.',
                        oldValues: [
                            'status' => $currentStatus->value,
                            'checked_in_at' => $previousCheckedInAt,
                        ],
                        newValues: [
                            'status' => $nextStatus,
                            'checked_in_at' => $checkedInAt->toIso8601String(),
                        ],
                        source: 'assistance_dashboard',
                    );
                } else {
                    $nextStatus = $currentStatus === AppointmentBookingStatus::WaitingAttention
                        ? AppointmentBookingStatus::Confirmed->value
                        : $currentStatus->value;

                    $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                        'checked_in_at' => null,
                        'checked_in_by_user_id' => null,
                        'status' => $nextStatus,
                    ]));

                    $this->bookingAudit->record(
                        booking: $locked,
                        eventType: 'check_in_reverted',
                        actor: $actor,
                        fromStatus: $currentStatus->value,
                        toStatus: $nextStatus,
                        notes: 'Estado revertido a Por Chequear en admisión.',
                        oldValues: [
                            'status' => $currentStatus->value,
                            'checked_in_at' => $previousCheckedInAt,
                        ],
                        newValues: [
                            'status' => $nextStatus,
                            'checked_in_at' => null,
                        ],
                        source: 'assistance_dashboard',
                    );
                }

                return $locked->refresh();
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'toggle_check_in', $exception);
        }
    }

    public function confirmBooking(AppointmentBooking $booking, User $actor): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'confirm');

        $currentStatus = $booking->statusEnum();
        if ($currentStatus->isTerminal()) {
            $this->auditAndRethrowValidation(
                $booking,
                $actor,
                'confirm',
                ValidationException::withMessages([
                    'status' => "No se puede confirmar una cita en estado «{$currentStatus->label()}».",
                ]),
            );
        }

        if ($currentStatus !== AppointmentBookingStatus::PendingConfirmation) {
            return $booking;
        }

        try {
            return $this->lifecycleService->transitionStatus(
                $booking,
                AppointmentBookingStatus::Confirmed,
                $actor,
                'Confirmada por personal asistencial.',
            );
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'confirm', $exception);
        }
    }

    public function sendToPreconsultation(AppointmentBooking $booking, User $actor): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'send_to_preconsultation');

        try {
            return DB::transaction(function () use ($booking, $actor): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'send_to_preconsultation');

                $currentStatus = $locked->statusEnum();
                if (
                    $currentStatus->isTerminal()
                    || in_array($currentStatus, [
                        AppointmentBookingStatus::Preconsultation,
                        AppointmentBookingStatus::ReadyForConsultation,
                        AppointmentBookingStatus::InConsultation,
                    ], true)
                ) {
                    throw ValidationException::withMessages([
                        'status' => "La cita se encuentra en estado «{$currentStatus->label()}» y no puede enviarse a Preconsulta.",
                    ]);
                }

                if ($locked->checked_in_at === null) {
                    throw ValidationException::withMessages([
                        'status' => 'Debe marcar la cita como Chequeada antes de pasar a Preconsulta.',
                    ]);
                }

                return $this->lifecycleService->transitionStatus(
                    $locked,
                    AppointmentBookingStatus::Preconsultation,
                    $actor,
                    'Enviada a preconsulta desde Dashboard Personal Asistencial.',
                    bypassSequenceCheck: true,
                );
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'send_to_preconsultation', $exception);
        }
    }

    public function callPatient(AppointmentBooking $booking, User $actor): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'call_patient');

        try {
            return DB::transaction(function () use ($booking, $actor): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'call_patient');

                $currentStatus = $locked->statusEnum();
                if (! in_array($currentStatus, self::CALLABLE_STATUSES, true)) {
                    throw ValidationException::withMessages([
                        'status' => "No se puede llamar a un paciente en estado «{$currentStatus->label()}».",
                    ]);
                }

                if ($locked->arrival_order === null) {
                    throw ValidationException::withMessages([
                        'status' => 'Debe asignar un turno al paciente antes de realizar el llamado.',
                    ]);
                }

                $previousCallCount = (int) ($locked->call_count ?? 0);
                $nextCallCount = $previousCallCount + 1;
                $calledAt = now();

                $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                    'called_at' => $calledAt,
                    'called_by_user_id' => $actor->id,
                    'call_count' => $nextCallCount,
                ]));

                $this->bookingAudit->record(
                    booking: $locked,
                    eventType: 'patient_called',
                    actor: $actor,
                    fromStatus: $currentStatus->value,
                    toStatus: $currentStatus->value,
                    notes: "Llamado #{$nextCallCount} registrado para el turno #{$locked->arrival_order}.",
                    oldValues: ['call_count' => $previousCallCount],
                    newValues: [
                        'call_count' => $nextCallCount,
                        'called_at' => $calledAt->toIso8601String(),
                    ],
                    metadata: [
                        'arrival_order' => $locked->arrival_order,
                        'call_count' => $nextCallCount,
                    ],
                    source: 'assistance_dashboard',
                );

                return $locked->refresh();
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'call_patient', $exception);
        }
    }

    public function markDeferred(AppointmentBooking $booking, User $actor): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'mark_deferred');

        try {
            return DB::transaction(function () use ($booking, $actor): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'mark_deferred');

                $currentStatus = $locked->statusEnum();
                if (! in_array($currentStatus, self::CALLABLE_STATUSES, true)) {
                    throw ValidationException::withMessages([
                        'status' => "No se puede marcar como rezagado un paciente en estado «{$currentStatus->label()}».",
                    ]);
                }

                if ($locked->arrival_order === null || $locked->doctor_id === null || $locked->appointment_date === null) {
                    throw ValidationException::withMessages([
                        'status' => 'El paciente debe tener un turno asignado para poder marcarlo como rezagado.',
                    ]);
                }

                if ($locked->called_at === null) {
                    throw ValidationException::withMessages([
                        'status' => 'Debe registrar el llamado al paciente antes de marcarlo como rezagado.',
                    ]);
                }

                if ($locked->deferred_at !== null && $locked->called_at->lte($locked->deferred_at)) {
                    throw ValidationException::withMessages([
                        'status' => 'Debe registrar un nuevo llamado antes de volver a marcar al paciente como rezagado.',
                    ]);
                }

                $orders = AppointmentBooking::query()
                    ->where('doctor_id', $locked->doctor_id)
                    ->whereDate('appointment_date', $locked->appointment_date->toDateString())
                    ->whereNotIn('status', [
                        AppointmentBookingStatus::Cancelled->value,
                        AppointmentBookingStatus::Expired->value,
                    ])
                    ->whereNotNull('arrival_order')
                    ->lockForUpdate()
                    ->pluck('arrival_order');

                $previousOrder = (int) $locked->arrival_order;
                $previousDeferredCount = (int) ($locked->deferred_count ?? 0);
                $maxAssigned = (int) ($orders->max() ?? $previousOrder);
                $nextOrder = $maxAssigned + 1;
                $nextDeferredCount = $previousDeferredCount + 1;
                $deferredAt = now();

                $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                    'arrival_order' => $nextOrder,
                    'deferred_at' => $deferredAt,
                    'deferred_by_user_id' => $actor->id,
                    'deferred_count' => $nextDeferredCount,
                ]));

                $this->bookingAudit->record(
                    booking: $locked,
                    eventType: 'patient_deferred',
                    actor: $actor,
                    fromStatus: $currentStatus->value,
                    toStatus: $currentStatus->value,
                    notes: "Paciente marcado como rezagado por no atender el llamado. Movido del turno #{$previousOrder} al #{$nextOrder}.",
                    oldValues: [
                        'arrival_order' => $previousOrder,
                        'deferred_count' => $previousDeferredCount,
                    ],
                    newValues: [
                        'arrival_order' => $nextOrder,
                        'deferred_count' => $nextDeferredCount,
                    ],
                    metadata: [
                        'previous_arrival_order' => $previousOrder,
                        'new_arrival_order' => $nextOrder,
                        'deferred_count' => $nextDeferredCount,
                    ],
                    source: 'assistance_dashboard',
                );

                return $locked->refresh();
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'mark_deferred', $exception);
        }
    }

    public function cancelBooking(AppointmentBooking $booking, User $actor, string $reason): AppointmentBooking
    {
        $this->assertBookingInActorScope($booking, $actor, 'cancel');

        try {
            return DB::transaction(function () use ($booking, $actor, $reason): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'cancel');

                if ($locked->statusEnum()->isTerminal()) {
                    throw ValidationException::withMessages([
                        'status' => "La cita ya se encuentra en estado terminal («{$locked->statusEnum()->label()}»).",
                    ]);
                }

                if ($locked->arrival_order !== null) {
                    $this->bookingAudit->withoutObserverAudit(
                        $locked->id,
                        fn () => $locked->update(['arrival_order' => null]),
                    );
                }

                return $this->lifecycleService->cancelBooking(
                    $locked,
                    $actor,
                    $reason,
                    enforce24HourWindow: false,
                );
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'cancel', $exception);
        }
    }

    public function getBookingDetails(AppointmentBooking $booking, User $actor): array
    {
        $this->assertBookingInActorScope($booking, $actor, 'details_viewed');

        $this->bookingAudit->recordDetailsViewed($booking, $actor, 'assistance_dashboard');

        $canViewAudit = $this->isActingAsSuperuser($actor);

        $relations = [
            'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,phone_mobile,phone_landline,gender,birth_date,photo_path',
            'bookedBy:id,name',
            'confirmedBy:id,name',
            'checkedInBy:id,name',
            'calledBy:id,name',
            'deferredBy:id,name',
            'rescheduledBy:id,name',
            'cancelledBy:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'specialty:id,name',
            'doctor.user:id,name',
            'doctor.user.usersProfile:id,user_id,photo_path',
            'appointmentSlot.facilitySpace:id,name,code',
            'appointmentSlot.consultingRoom:id,name,code',
            'attachedDocuments:id,patient_user_id,description,document_date,original_name,mime_type,size_bytes',
        ];

        if ($canViewAudit) {
            $relations[] = 'statusHistories.changedBy:id,name';
        }

        $booking->unsetRelation('statusHistories');
        $booking->loadMissing($relations);

        $statusEnum = $booking->statusEnum();
        $modalityEnum = $booking->appointment_modality instanceof AppointmentModality
            ? $booking->appointment_modality
            : AppointmentModality::InPerson;
        $badge = $this->resolveStatusBadge($booking, $statusEnum);

        $profile = $booking->patient?->usersProfile?->first();
        $documentId = 'Sin documento';
        if ($profile !== null && $profile->dni !== null && trim($profile->dni) !== '') {
            $prefix = $profile->nacionality?->value ?? 'V';
            $documentId = "{$prefix}-".trim($profile->dni);
        }

        $doctorProfile = $booking->doctor?->user?->usersProfile?->first();
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $formatDateTime = static fn ($value): ?string => $value !== null
            ? CarbonImmutable::parse($value)->setTimezone($clinicTimezone)->locale('es')->isoFormat('D MMM YYYY, hh:mm A')
            : null;

        $roomLabel = $booking->appointmentSlot?->facilitySpace?->name
            ?? $booking->appointmentSlot?->consultingRoom?->name
            ?? $booking->appointmentSlot?->consulting_room
            ?? $booking->outpatient_location
            ?? 'Por asignar';

        $labExams = [];
        if (is_array($booking->lab_exams)) {
            foreach ($booking->lab_exams as $exam) {
                if (is_string($exam) && trim($exam) !== '') {
                    $labExams[] = trim($exam);
                } elseif (is_array($exam)) {
                    $label = $exam['name'] ?? $exam['label'] ?? $exam['title'] ?? null;
                    if (is_string($label) && trim($label) !== '') {
                        $labExams[] = trim($label);
                    }
                }
            }
        }

        $attachedDocuments = $booking->attachedDocuments
            ->map(static fn ($doc): array => [
                'id' => (int) $doc->id,
                'originalName' => (string) ($doc->original_name ?? 'Documento'),
                'description' => $doc->description !== null && trim((string) $doc->description) !== ''
                    ? trim((string) $doc->description)
                    : null,
                'mimeType' => $doc->mime_type ? (string) $doc->mime_type : null,
                'documentDate' => $doc->document_date?->toDateString(),
            ])
            ->values()
            ->all();

        $statusHistories = $canViewAudit
            ? $booking->statusHistories
                ->sortByDesc(static fn (AppointmentBookingStatusHistory $h): string => sprintf(
                    '%012d-%012d',
                    $h->created_at?->getTimestamp() ?? 0,
                    (int) $h->id,
                ))
                ->map(function (AppointmentBookingStatusHistory $history) use ($formatDateTime): array {
                    $descriptor = $this->bookingAudit->describeEvent(
                        (string) $history->event_type,
                        (string) $history->to_status,
                    );

                    return [
                        'id' => (int) $history->id,
                        'eventType' => (string) $history->event_type,
                        'eventLabel' => $descriptor['label'],
                        'eventTone' => $descriptor['tone'],
                        'actionCategory' => (string) ($history->action_category ?: $descriptor['category']),
                        'source' => $history->source,
                        'sourceLabel' => $this->bookingAudit->formatSourceLabel($history->source),
                        'fromStatusLabel' => $history->from_status !== null
                            ? AppointmentBookingStatus::resolve((string) $history->from_status)->label()
                            : null,
                        'toStatusLabel' => AppointmentBookingStatus::resolve((string) $history->to_status)->label(),
                        'changedByName' => $history->changedBy?->name ?? 'Sistema',
                        'changedByRole' => $history->changed_by_role,
                        'changedByRoleLabel' => $this->bookingAudit->formatRoleLabel($history->changed_by_role),
                        'notes' => $history->notes,
                        'changes' => $this->bookingAudit->formatDiffChanges(
                            $history->old_values,
                            $history->new_values,
                        ),
                        'ipAddress' => $history->ip_address,
                        'createdAtFormatted' => $formatDateTime($history->created_at),
                    ];
                })
                ->values()
                ->all()
            : [];

        return [
            'id' => $booking->id,
            'code' => (string) $booking->code,
            'status' => $statusEnum->value,
            'statusLabel' => $statusEnum->label(),
            'statusBadge' => $badge,
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentDateFormatted' => $booking->appointment_date !== null
                ? CarbonImmutable::parse($booking->appointment_date->toDateString())->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')
                : null,
            'appointmentTime' => substr((string) $booking->appointment_time, 0, 5),
            'formattedTime' => $this->formatTime12h($booking->appointment_time),
            'modalityLabel' => $modalityEnum->label(),
            'queueNumber' => $booking->queue_number,
            'arrivalOrder' => $booking->arrival_order,
            'sequenceNumber' => $booking->sequence_number,
            'createdAtFormatted' => $formatDateTime($booking->created_at),
            'patientName' => $booking->patient?->name ?? 'Paciente',
            'patientPhotoUrl' => $profile?->photo_url,
            'documentId' => $documentId,
            'patientEmail' => $booking->patient?->email,
            'patientPhone' => $profile?->phone_mobile ?? $profile?->phone_landline,
            'patientGender' => $profile?->gender?->label(),
            'patientBirthDate' => $profile?->birth_date?->toDateString(),
            'bookedByName' => $booking->bookedBy?->name,
            'healthCenterName' => $booking->healthCenter?->name ?? $booking->outpatient_center,
            'branchName' => $booking->ambulatory?->name ?? $booking->outpatient_location,
            'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name ?? 'Especialidad',
            'doctorName' => $booking->doctor?->user?->name ?? $booking->doctor_name ?? 'Médico por asignar',
            'doctorPhotoUrl' => $doctorProfile?->photo_url,
            'roomLabel' => $roomLabel,
            'consultationReason' => $booking->consultation_reason,
            'referralNotes' => $booking->referral_notes,
            'labExams' => $labExams,
            'attachedDocuments' => $attachedDocuments,
            'confirmedAtFormatted' => $formatDateTime($booking->confirmed_at),
            'confirmedByName' => $booking->confirmedBy?->name,
            'checkedInAtFormatted' => $formatDateTime($booking->checked_in_at),
            'checkedInByName' => $booking->checkedInBy?->name,
            'calledAtFormatted' => $formatDateTime($booking->called_at),
            'calledByName' => $booking->calledBy?->name,
            'callCount' => (int) ($booking->call_count ?? 0),
            'deferredAtFormatted' => $formatDateTime($booking->deferred_at),
            'deferredByName' => $booking->deferredBy?->name,
            'deferredCount' => (int) ($booking->deferred_count ?? 0),
            'rescheduledAtFormatted' => $formatDateTime($booking->rescheduled_at),
            'rescheduledByName' => $booking->rescheduledBy?->name,
            'cancelledAtFormatted' => $formatDateTime($booking->cancelled_at),
            'cancelledByName' => $booking->cancelledBy?->name,
            'cancellationReason' => $booking->cancellation_reason,
            'canViewAudit' => $canViewAudit,
            'statusHistories' => $statusHistories,
        ];
    }

    public function getRescheduleOptions(AppointmentBooking $booking, User $actor): array
    {
        $this->assertBookingInActorScope($booking, $actor);

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $todayStr = CarbonImmutable::now($clinicTimezone)->toDateString();

        $booking->loadMissing([
            'patient:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'specialty:id,name',
            'doctor:id,user_id,professional_prefix',
            'doctor.user:id,name',
            'doctor.user.usersProfile:id,user_id,first_name,last_name,gender',
        ]);

        $modality = $booking->appointment_modality instanceof AppointmentModality
            ? $booking->appointment_modality->value
            : AppointmentModality::InPerson->value;

        $basePayload = [
            'id' => $booking->id,
            'code' => (string) $booking->code,
            'patientName' => $booking->patient?->name ?? 'Paciente',
            'healthCenterId' => $booking->health_center_id,
            'healthCenterName' => $booking->healthCenter?->name ?? $booking->outpatient_center,
            'ambulatoryId' => $booking->ambulatory_id,
            'branchName' => $booking->ambulatory?->name ?? $booking->outpatient_location,
            'medicalSpecialtyId' => $booking->medical_specialty_id,
            'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name,
            'doctorId' => $booking->doctor_id,
            'doctorName' => $booking->doctor !== null
                ? $this->formatDoctorLabel($booking->doctor)
                : ($booking->doctor_name ?? 'Médico por asignar'),
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentTime' => $booking->appointment_time,
            'appointmentModality' => $modality,
        ];

        if ($booking->statusEnum()->isTerminal()) {
            return [
                'canReschedule' => false,
                'reason' => "No se puede reprogramar una cita en estado «{$booking->statusEnum()->label()}».",
                'today' => $todayStr,
                'booking' => $basePayload,
                'branches' => [],
            ];
        }

        if ($booking->health_center_id === null || $booking->medical_specialty_id === null) {
            return [
                'canReschedule' => false,
                'reason' => 'La cita no tiene centro de salud o especialidad vinculada para reprogramar.',
                'today' => $todayStr,
                'booking' => $basePayload,
                'branches' => [],
            ];
        }

        $branches = Ambulatory::query()
            ->where('health_center_id', $booking->health_center_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $doctors = Doctor::query()
            ->where('is_active', true)
            ->whereHas('healthCenters', fn ($q) => $q->where('health_centers.id', $booking->health_center_id)->where('health_centers.is_active', true))
            ->whereHas('specialties', fn ($q) => $q->where('medical_specialties.id', $booking->medical_specialty_id)->where('medical_specialties.is_active', true))
            ->with([
                'user:id,name',
                'user.usersProfile:id,user_id,first_name,last_name,gender',
                'ambulatories:id,health_center_id,is_active',
                'specialties:id,is_active',
                'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            ])
            ->get();

        $branchOptions = [];
        foreach ($branches as $branch) {
            $branchDoctors = [];
            foreach ($doctors as $doctor) {
                if (! $doctor->ambulatories->contains('id', $branch->id)) {
                    continue;
                }

                $specialtyIdsByBranch = $doctor->specialtyIdsByBranch();
                $branchSpecialties = $specialtyIdsByBranch[$branch->id] ?? [];

                if (! in_array((int) $booking->medical_specialty_id, $branchSpecialties, true)) {
                    continue;
                }

                $branchDoctors[] = [
                    'id' => $doctor->id,
                    'name' => $this->formatDoctorLabel($doctor),
                ];
            }

            usort($branchDoctors, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

            $branchOptions[] = [
                'id' => $branch->id,
                'name' => $branch->name,
                'doctors' => $branchDoctors,
            ];
        }

        return [
            'canReschedule' => true,
            'reason' => null,
            'today' => $todayStr,
            'booking' => $basePayload,
            'branches' => $branchOptions,
        ];
    }

    public function getRescheduleAvailability(
        AppointmentBooking $booking,
        User $actor,
        int $ambulatoryId,
        int $doctorId,
        ?string $month = null,
    ): array {
        $this->assertBookingInActorScope($booking, $actor);

        if ($booking->health_center_id === null || $booking->medical_specialty_id === null) {
            throw ValidationException::withMessages([
                'ambulatory_id' => 'La cita no tiene centro de salud o especialidad configurada.',
            ]);
        }

        $branch = Ambulatory::query()
            ->where('id', $ambulatoryId)
            ->where('health_center_id', $booking->health_center_id)
            ->where('is_active', true)
            ->first();

        if ($branch === null) {
            throw ValidationException::withMessages([
                'ambulatory_id' => 'La sucursal seleccionada no pertenece al mismo centro de salud de la cita original.',
            ]);
        }

        $doctor = Doctor::query()
            ->where('id', $doctorId)
            ->where('is_active', true)
            ->first();

        if (
            $doctor === null
            || ! $doctor->isAssignedToFacility((int) $booking->health_center_id, $branch->id)
            || ! $doctor->offersSpecialtyAtBranch($branch->id, (int) $booking->medical_specialty_id)
        ) {
            throw ValidationException::withMessages([
                'doctor_id' => 'El médico seleccionado no atiende esta especialidad en la sucursal elegida.',
            ]);
        }

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $now = CarbonImmutable::now($clinicTimezone);
        $today = $now->startOfDay();
        $todayStr = $today->toDateString();
        $nowTime = $now->format('H:i');

        $requestedMonth = $month !== null && preg_match('/^\d{4}-\d{2}$/', $month) === 1
            ? CarbonImmutable::createFromFormat('Y-m', $month, $clinicTimezone)->startOfMonth()
            : $today->startOfMonth();

        if ($requestedMonth->lt($today->startOfMonth())) {
            $requestedMonth = $today->startOfMonth();
        }

        $scanStart = $today;
        $scanEnd = $today->addMonths(6)->endOfMonth();

        $bookingModality = $booking->appointment_modality instanceof AppointmentModality
            ? $booking->appointment_modality->value
            : (is_string($booking->appointment_modality) && in_array($booking->appointment_modality, AppointmentModality::values(), true)
                ? $booking->appointment_modality
                : AppointmentModality::InPerson->value);

        $slots = AppointmentSlot::query()
            ->where('health_center_id', $booking->health_center_id)
            ->where('ambulatory_id', $branch->id)
            ->where('medical_specialty_id', $booking->medical_specialty_id)
            ->where('doctor_id', $doctor->id)
            ->whereDate('slot_date', '>=', $scanStart->toDateString())
            ->whereDate('slot_date', '<=', $scanEnd->toDateString())
            ->where('slot_type', SlotType::Attention->value)
            ->where('visibility', SlotVisibility::Public->value)
            ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
            ->where('capacity', '>', 0)
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->where(static function ($q): void {
                $q->whereNull('facility_space_id')
                    ->orWhereHas('facilitySpace', static fn ($sp) => $sp->effectivelyActive());
            })
            ->where(static function ($q): void {
                $q->whereNull('consulting_room_id')
                    ->orWhereHas('consultingRoom', static fn ($cr) => $cr->effectivelyActive());
            })
            ->with(['facilitySpace:id,name,code', 'consultingRoom:id,name,code'])
            ->orderBy('slot_date')
            ->orderBy('queue_number')
            ->orderBy('start_time')
            ->get();

        if ($slots->isEmpty()) {
            return [
                'month' => $requestedMonth->format('Y-m'),
                'today' => $todayStr,
                'first_available_date' => null,
                'available_months' => [],
                'days' => [],
                'day_summaries' => [],
            ];
        }

        $nonWorkingDays = NonWorkingDay::query()
            ->where(function ($q) use ($doctor, $booking): void {
                $q->where(function ($global): void {
                    $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                })
                    ->orWhere('doctor_id', $doctor->id)
                    ->orWhere(function ($spec) use ($booking): void {
                        $spec->whereNull('doctor_id')->where('medical_specialty_id', $booking->medical_specialty_id);
                    });
            })
            ->get(['date', 'is_recurring']);

        $blockedExactDates = [];
        $blockedRecurringMonthDays = [];

        foreach ($nonWorkingDays as $nwd) {
            if (! $nwd->date) {
                continue;
            }
            $blockedExactDates[$nwd->date->toDateString()] = true;
            if ($nwd->is_recurring) {
                $blockedRecurringMonthDays[$nwd->date->format('m-d')] = true;
            }
        }

        $otherBookings = AppointmentBooking::query()
            ->where('id', '!=', $booking->id)
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', '>=', $scanStart->toDateString())
            ->whereDate('appointment_date', '<=', $scanEnd->toDateString())
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->get(['appointment_slot_id', 'appointment_date', 'appointment_time', 'appointment_modality']);

        $bookingsBySlotId = [];
        $bookingsByDateTime = [];
        $bookingsByDate = [];
        $bookingsByDateModality = [];

        foreach ($otherBookings as $other) {
            if ($other->appointment_slot_id !== null) {
                $bookingsBySlotId[$other->appointment_slot_id] = ($bookingsBySlotId[$other->appointment_slot_id] ?? 0) + 1;
            }

            if ($other->appointment_date !== null) {
                $otherDateStr = $other->appointment_date->toDateString();
                $otherTime = substr((string) $other->appointment_time, 0, 5);
                $dtKey = $otherDateStr.'|'.$otherTime;
                $bookingsByDateTime[$dtKey] = ($bookingsByDateTime[$dtKey] ?? 0) + 1;
                $bookingsByDate[$otherDateStr] = ($bookingsByDate[$otherDateStr] ?? 0) + 1;

                $otherModality = $other->appointment_modality instanceof AppointmentModality
                    ? $other->appointment_modality->value
                    : (is_string($other->appointment_modality) ? $other->appointment_modality : AppointmentModality::InPerson->value);
                $bookingsByDateModality[$otherDateStr][$otherModality] = ($bookingsByDateModality[$otherDateStr][$otherModality] ?? 0) + 1;
            }
        }

        $sameBranchAndDoctor = (int) $branch->id === (int) $booking->ambulatory_id
            && (int) $doctor->id === (int) $booking->doctor_id;
        $originalDateStr = $booking->appointment_date?->toDateString();

        $slotsByDate = [];
        foreach ($slots as $slot) {
            if ($slot->slot_date === null) {
                continue;
            }

            $dateStr = $slot->slot_date->toDateString();
            $monthDay = $slot->slot_date->format('m-d');

            if (isset($blockedExactDates[$dateStr]) || isset($blockedRecurringMonthDays[$monthDay])) {
                continue;
            }

            // Force changing at least date, branch, or doctor when rescheduling by day & quotas.
            if ($sameBranchAndDoctor && $originalDateStr !== null && $dateStr === $originalDateStr) {
                continue;
            }

            $slotsByDate[$dateStr][] = $slot;
        }

        $allAvailableDays = [];
        $allDaySummaries = [];
        $availableMonthsSet = [];
        $firstAvailableDate = null;

        foreach ($slotsByDate as $dateStr => $daySlots) {
            $totalPlannedMax = 0;
            $totalSlotOccupied = 0;

            foreach ($daySlots as $slot) {
                $totalPlannedMax += (int) $slot->capacity;
                $startTime = substr((string) $slot->start_time, 0, 5);
                $dtKey = $dateStr.'|'.$startTime;
                $slotBookings = max(
                    $bookingsBySlotId[$slot->id] ?? 0,
                    $bookingsByDateTime[$dtKey] ?? 0,
                );

                if ($slot->status === SlotStatus::Booked) {
                    $totalSlotOccupied += max((int) $slot->capacity, $slotBookings);
                } else {
                    $totalSlotOccupied += min((int) $slot->capacity, $slotBookings);
                }
            }

            $totalDailyBooked = max($totalSlotOccupied, $bookingsByDate[$dateStr] ?? 0);
            $doctorRemainingSpots = max(0, $totalPlannedMax - $totalDailyBooked);

            $modalitySlots = array_values(array_filter(
                $daySlots,
                static fn (AppointmentSlot $slot): bool => ($slot->appointment_modality ?? AppointmentModality::InPerson)->value === $bookingModality,
            ));

            if ($modalitySlots === []) {
                continue;
            }

            $modalityMaxPatients = 0;
            $modalitySlotOccupied = 0;
            $openSlots = [];
            $seenTimes = [];
            $fallbackCounter = 0;

            foreach ($modalitySlots as $slot) {
                $modalityMaxPatients += (int) $slot->capacity;
                $startTime = substr((string) $slot->start_time, 0, 5);
                $dtKey = $dateStr.'|'.$startTime;
                $slotBookings = max(
                    $bookingsBySlotId[$slot->id] ?? 0,
                    $bookingsByDateTime[$dtKey] ?? 0,
                );

                if ($slot->status === SlotStatus::Booked) {
                    $modalitySlotOccupied += max((int) $slot->capacity, $slotBookings);

                    continue;
                }

                $modalitySlotOccupied += min((int) $slot->capacity, $slotBookings);

                if ($booking->appointment_slot_id !== null && $slot->id === $booking->appointment_slot_id) {
                    continue;
                }

                if ($dateStr === $todayStr && $startTime <= $nowTime) {
                    continue;
                }

                $remainingCapacity = (int) $slot->capacity - $slotBookings;
                if ($remainingCapacity <= 0) {
                    continue;
                }

                if (isset($seenTimes[$startTime])) {
                    continue;
                }
                $seenTimes[$startTime] = true;

                $fallbackCounter += 1;
                $queueNumber = $slot->queue_number ?? $fallbackCounter;
                $slotModality = $slot->appointment_modality ?? AppointmentModality::InPerson;
                $hourInt = (int) substr($startTime, 0, 2);
                $shiftLabel = $hourInt >= 12 ? 'Jornada Tarde' : 'Jornada Mañana';
                $roomLabel = $slot->facilitySpace?->name
                    ?? $slot->consultingRoom?->name
                    ?? $slot->consulting_room;

                $openSlots[] = [
                    'slot_id' => $slot->id,
                    'queue_number' => $queueNumber,
                    'value' => $startTime,
                    'label' => "Cupo #{$queueNumber}",
                    'end_time' => substr((string) $slot->end_time, 0, 5),
                    'shift_label' => $shiftLabel,
                    'shift_window' => '',
                    'appointment_modality' => $slotModality->value,
                    'appointment_modality_label' => $slotModality->shortLabel(),
                    'consulting_room' => $roomLabel,
                    'remaining_capacity' => $remainingCapacity,
                ];
            }

            $modalityDirectBooked = $bookingsByDateModality[$dateStr][$bookingModality] ?? 0;
            $modalityBookedCount = max($modalitySlotOccupied, $modalityDirectBooked);
            $modalityRemainingSpots = max(0, $modalityMaxPatients - $modalityBookedCount);
            $openSlotsCapacity = array_sum(array_column($openSlots, 'remaining_capacity'));

            $availableSpots = min($openSlotsCapacity, $modalityRemainingSpots, $doctorRemainingSpots);

            if ($availableSpots <= 0 || $openSlots === []) {
                continue;
            }

            usort(
                $openSlots,
                static fn (array $a, array $b): int => [$a['queue_number'], $a['value']] <=> [$b['queue_number'], $b['value']],
            );

            if (count($openSlots) > $availableSpots) {
                $openSlots = array_slice($openSlots, 0, $availableSpots);
            }

            $allAvailableDays[$dateStr] = $openSlots;
            $allDaySummaries[$dateStr] = [
                'date' => $dateStr,
                'max_patients' => $modalityMaxPatients,
                'booked_count' => min($modalityMaxPatients, max(0, $modalityMaxPatients - $availableSpots)),
                'available_spots' => $availableSpots,
                'next_queue_number' => $openSlots[0]['queue_number'] ?? null,
                'shift_label' => $openSlots[0]['shift_label'] ?? null,
                'consulting_room' => $openSlots[0]['consulting_room'] ?? null,
            ];

            $monthKey = substr($dateStr, 0, 7);
            $availableMonthsSet[$monthKey] = true;

            if ($firstAvailableDate === null) {
                $firstAvailableDate = $dateStr;
            }
        }

        $availableMonths = array_keys($availableMonthsSet);
        sort($availableMonths);

        $activeMonthKey = $requestedMonth->format('Y-m');
        if ($month === null && $firstAvailableDate !== null && ! isset($availableMonthsSet[$activeMonthKey])) {
            $activeMonthKey = substr($firstAvailableDate, 0, 7);
        }

        $monthDays = [];
        $monthDaySummaries = [];
        foreach ($allAvailableDays as $dateStr => $dayOpenSlots) {
            if (! str_starts_with($dateStr, $activeMonthKey.'-')) {
                continue;
            }

            $monthDays[$dateStr] = $dayOpenSlots;
            if (isset($allDaySummaries[$dateStr])) {
                $monthDaySummaries[$dateStr] = $allDaySummaries[$dateStr];
            }
        }

        ksort($monthDays);
        ksort($monthDaySummaries);

        return [
            'month' => $activeMonthKey,
            'today' => $todayStr,
            'first_available_date' => $firstAvailableDate,
            'available_months' => $availableMonths,
            'days' => $monthDays,
            'day_summaries' => $monthDaySummaries,
        ];
    }

    public function rescheduleBooking(
        AppointmentBooking $booking,
        User $actor,
        int $ambulatoryId,
        int $doctorId,
        string $targetDate,
        ?int $targetSlotId = null,
        ?string $targetTime = null,
    ): AppointmentBooking {
        $this->assertBookingInActorScope($booking, $actor, 'reschedule');

        try {
            return DB::transaction(function () use ($booking, $actor, $ambulatoryId, $doctorId, $targetDate, $targetSlotId, $targetTime): AppointmentBooking {
                /** @var AppointmentBooking $locked */
                $locked = AppointmentBooking::query()
                    ->with(['appointmentSlot.schedule', 'doctor.user', 'patient'])
                    ->lockForUpdate()
                    ->findOrFail($booking->id);

                $this->assertBookingInActorScope($locked, $actor, 'reschedule');

                $currentStatus = $locked->statusEnum();
                if ($currentStatus->isTerminal()) {
                    throw ValidationException::withMessages([
                        'status' => "No puedes reprogramar una cita en estado «{$currentStatus->label()}».",
                    ]);
                }

                if ($locked->health_center_id === null || $locked->medical_specialty_id === null) {
                    throw ValidationException::withMessages([
                        'ambulatory_id' => 'La cita no tiene centro de salud o especialidad vinculada para reprogramación.',
                    ]);
                }

                $branch = Ambulatory::query()
                    ->where('id', $ambulatoryId)
                    ->where('health_center_id', $locked->health_center_id)
                    ->where('is_active', true)
                    ->first();

                if ($branch === null) {
                    throw ValidationException::withMessages([
                        'ambulatory_id' => 'La sucursal seleccionada debe estar activa y pertenecer al mismo centro de salud de la cita original.',
                    ]);
                }

                $doctor = Doctor::query()
                    ->with('user:id,name')
                    ->where('id', $doctorId)
                    ->where('is_active', true)
                    ->first();

                if (
                    $doctor === null
                    || ! $doctor->isAssignedToFacility((int) $locked->health_center_id, $branch->id)
                    || ! $doctor->offersSpecialtyAtBranch($branch->id, (int) $locked->medical_specialty_id)
                ) {
                    throw ValidationException::withMessages([
                        'doctor_id' => 'El médico seleccionado no está habilitado para esta especialidad en la sucursal elegida.',
                    ]);
                }

                $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
                $now = CarbonImmutable::now($clinicTimezone);
                $todayStr = $now->toDateString();
                $nowTimeStr = $now->format('H:i');

                $parsedTargetDate = CarbonImmutable::parse($targetDate, $clinicTimezone);
                $targetDateStr = $parsedTargetDate->toDateString();

                if ($targetDateStr < $todayStr) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'No puedes reprogramar una cita hacia una fecha pasada.',
                    ]);
                }

                if (
                    (int) $branch->id === (int) $locked->ambulatory_id
                    && (int) $doctor->id === (int) $locked->doctor_id
                    && $targetDateStr === $locked->appointment_date?->toDateString()
                ) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'Debes elegir una fecha, sucursal o médico diferente al de la cita original.',
                    ]);
                }

                $isBlockedDay = NonWorkingDay::query()
                    ->where(function ($q) use ($doctor, $locked): void {
                        $q->where(function ($global): void {
                            $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                        })
                            ->orWhere('doctor_id', $doctor->id)
                            ->orWhere(function ($spec) use ($locked): void {
                                $spec->whereNull('doctor_id')->where('medical_specialty_id', $locked->medical_specialty_id);
                            });
                    })
                    ->get(['date', 'is_recurring'])
                    ->contains(fn (NonWorkingDay $nwd): bool => $nwd->date !== null && (
                        $nwd->date->toDateString() === $targetDateStr
                        || ($nwd->is_recurring && $nwd->date->format('m-d') === $parsedTargetDate->format('m-d'))
                    ));

                if ($isBlockedDay) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'La fecha seleccionada corresponde a un día no laborable.',
                    ]);
                }

                $bookingModality = $locked->appointment_modality instanceof AppointmentModality
                    ? $locked->appointment_modality->value
                    : (is_string($locked->appointment_modality) && in_array($locked->appointment_modality, AppointmentModality::values(), true)
                        ? $locked->appointment_modality
                        : AppointmentModality::InPerson->value);

                $candidateSlots = AppointmentSlot::query()
                    ->where('health_center_id', $locked->health_center_id)
                    ->where('ambulatory_id', $branch->id)
                    ->where('medical_specialty_id', $locked->medical_specialty_id)
                    ->where('doctor_id', $doctor->id)
                    ->whereDate('slot_date', $targetDateStr)
                    ->where('slot_type', SlotType::Attention->value)
                    ->where('visibility', SlotVisibility::Public->value)
                    ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
                    ->where('capacity', '>', 0)
                    ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
                    ->where(static function ($q): void {
                        $q->whereNull('facility_space_id')
                            ->orWhereHas('facilitySpace', static fn ($sp) => $sp->effectivelyActive());
                    })
                    ->where(static function ($q): void {
                        $q->whereNull('consulting_room_id')
                            ->orWhereHas('consultingRoom', static fn ($cr) => $cr->effectivelyActive());
                    })
                    ->orderBy('queue_number')
                    ->orderBy('start_time')
                    ->lockForUpdate()
                    ->get();

                $otherBookings = AppointmentBooking::query()
                    ->where('id', '!=', $locked->id)
                    ->where('doctor_id', $doctor->id)
                    ->whereDate('appointment_date', $targetDateStr)
                    ->whereNotIn('status', [
                        AppointmentBookingStatus::Cancelled->value,
                        AppointmentBookingStatus::Expired->value,
                    ])
                    ->get(['appointment_slot_id', 'appointment_time', 'appointment_modality']);

                $occupiedBySlot = [];
                $occupiedByTime = [];
                $modalityDirectBooked = 0;

                foreach ($otherBookings as $other) {
                    if ($other->appointment_slot_id !== null) {
                        $occupiedBySlot[$other->appointment_slot_id] = ($occupiedBySlot[$other->appointment_slot_id] ?? 0) + 1;
                    }

                    $otherTime = substr((string) $other->appointment_time, 0, 5);
                    $occupiedByTime[$otherTime] = ($occupiedByTime[$otherTime] ?? 0) + 1;

                    $otherModality = $other->appointment_modality instanceof AppointmentModality
                        ? $other->appointment_modality->value
                        : (is_string($other->appointment_modality) ? $other->appointment_modality : AppointmentModality::InPerson->value);
                    if ($otherModality === $bookingModality) {
                        $modalityDirectBooked += 1;
                    }
                }

                $dailyMaxPatients = 0;
                $dailySlotOccupied = 0;
                $modalityMaxPatients = 0;
                $modalitySlotOccupied = 0;

                foreach ($candidateSlots as $daySlot) {
                    $cap = (int) $daySlot->capacity;
                    $slotStart = substr((string) $daySlot->start_time, 0, 5);
                    $slotOcc = max(
                        $occupiedBySlot[$daySlot->id] ?? 0,
                        $occupiedByTime[$slotStart] ?? 0,
                    );
                    $effectiveOcc = $daySlot->status === SlotStatus::Booked
                        ? max($cap, $slotOcc)
                        : min($cap, $slotOcc);

                    $dailyMaxPatients += $cap;
                    $dailySlotOccupied += $effectiveOcc;

                    $daySlotModality = ($daySlot->appointment_modality ?? AppointmentModality::InPerson)->value;
                    if ($daySlotModality === $bookingModality) {
                        $modalityMaxPatients += $cap;
                        $modalitySlotOccupied += $effectiveOcc;
                    }
                }

                $effectiveDailyBooked = max($dailySlotOccupied, $otherBookings->count());
                $effectiveModalityBooked = max($modalitySlotOccupied, $modalityDirectBooked);

                if (
                    $dailyMaxPatients <= 0
                    || $effectiveDailyBooked >= $dailyMaxPatients
                    || $modalityMaxPatients <= 0
                    || $effectiveModalityBooked >= $modalityMaxPatients
                ) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'Este día ya alcanzó el máximo de cupos disponibles. Selecciona otra fecha.',
                    ]);
                }

                $normalizedTargetTime = $targetTime !== null ? substr(trim($targetTime), 0, 5) : null;

                /** @var AppointmentSlot|null $newSlot */
                $newSlot = $candidateSlots->first(function (AppointmentSlot $candidate) use (
                    $targetSlotId,
                    $normalizedTargetTime,
                    $occupiedBySlot,
                    $occupiedByTime,
                    $locked,
                    $bookingModality,
                    $targetDateStr,
                    $todayStr,
                    $nowTimeStr,
                ): bool {
                    if ($candidate->status !== SlotStatus::Available) {
                        return false;
                    }

                    $candidateModality = ($candidate->appointment_modality ?? AppointmentModality::InPerson)->value;
                    if ($candidateModality !== $bookingModality) {
                        return false;
                    }

                    $candidateStart = substr((string) $candidate->start_time, 0, 5);
                    if ($targetSlotId === null && $normalizedTargetTime === null && $targetDateStr === $todayStr && $candidateStart <= $nowTimeStr) {
                        return false;
                    }

                    if ($targetSlotId !== null && $candidate->id !== $targetSlotId) {
                        return false;
                    }

                    if ($targetSlotId === null && $normalizedTargetTime !== null && $candidateStart !== $normalizedTargetTime) {
                        return false;
                    }

                    if ($locked->appointment_slot_id !== null && $candidate->id === $locked->appointment_slot_id) {
                        return false;
                    }

                    $occupied = max(
                        $occupiedBySlot[$candidate->id] ?? 0,
                        $occupiedByTime[$candidateStart] ?? 0,
                    );

                    return $occupied < (int) $candidate->capacity;
                });

                if ($newSlot === null) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'No hay cupos disponibles para la sucursal, médico y fecha seleccionados.',
                    ]);
                }

                $previousAmbulatoryId = $locked->ambulatory_id;
                $previousDoctorId = $locked->doctor_id;
                $previousDate = $locked->appointment_date?->toDateString();
                $previousTime = (string) $locked->appointment_time;
                $previousSlotId = $locked->appointment_slot_id;

                // Release previous slot if present.
                if ($previousSlotId !== null) {
                    $previousSlot = AppointmentSlot::query()->lockForUpdate()->find($previousSlotId);
                    if ($previousSlot !== null && $previousSlot->status === SlotStatus::Booked) {
                        $previousSlot->update([
                            'status' => SlotStatus::Available,
                            'patient_name' => null,
                        ]);
                    }
                }

                $newStartTime = substr((string) $newSlot->start_time, 0, 5);
                $newQueueNumber = $newSlot->queue_number ?? ($otherBookings->count() + 1);
                $newOccupiedCount = ($occupiedBySlot[$newSlot->id] ?? 0) + 1;

                if ($newOccupiedCount >= (int) $newSlot->capacity) {
                    $newSlot->update([
                        'status' => SlotStatus::Booked,
                        'patient_name' => $locked->patient?->name,
                    ]);
                }

                $resetCheckIn = in_array($currentStatus, [
                    AppointmentBookingStatus::WaitingAttention,
                    AppointmentBookingStatus::Preconsultation,
                    AppointmentBookingStatus::ReadyForConsultation,
                    AppointmentBookingStatus::InConsultation,
                ], true);

                $nextStatus = $resetCheckIn
                    ? AppointmentBookingStatus::Confirmed->value
                    : $locked->status;

                $doctorName = $doctor->user?->name ?? $locked->doctor_name;
                $updates = [
                    'ambulatory_id' => $branch->id,
                    'outpatient_center' => $locked->healthCenter?->name ?? $locked->outpatient_center,
                    'outpatient_location' => $branch->name,
                    'doctor_id' => $doctor->id,
                    'doctor_name' => $doctorName,
                    'appointment_date' => $targetDateStr,
                    'appointment_time' => $newStartTime,
                    'arrival_order_slot_hour' => AppointmentBooking::extractSlotHour($newStartTime),
                    'appointment_slot_id' => $newSlot->id,
                    'queue_number' => $newQueueNumber,
                    'arrival_order' => null,
                    'rescheduled_at' => now(),
                    'rescheduled_by_user_id' => $actor->id,
                    'reminder_48h_sent_at' => null,
                    'reminder_24h_sent_at' => null,
                    'status' => $nextStatus,
                ];

                if ($resetCheckIn || $locked->checked_in_at !== null) {
                    $updates['checked_in_at'] = null;
                    $updates['checked_in_by_user_id'] = null;
                }

                $previousArrivalOrder = $locked->arrival_order;
                $previousDoctorName = $locked->doctor_name;
                $previousBranchName = $locked->outpatient_location;
                $previousQueueNumber = $locked->queue_number;

                $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update($updates));

                $oldValues = [
                    'ambulatory_id' => $previousAmbulatoryId,
                    'outpatient_location' => $previousBranchName,
                    'doctor_id' => $previousDoctorId,
                    'doctor_name' => $previousDoctorName,
                    'appointment_date' => $previousDate,
                    'appointment_time' => substr($previousTime, 0, 5),
                    'queue_number' => $previousQueueNumber,
                    'arrival_order' => $previousArrivalOrder,
                ];
                $newValues = [
                    'ambulatory_id' => $branch->id,
                    'outpatient_location' => $branch->name,
                    'doctor_id' => $doctor->id,
                    'doctor_name' => $doctorName,
                    'appointment_date' => $targetDateStr,
                    'appointment_time' => $newStartTime,
                    'queue_number' => $newQueueNumber,
                    'arrival_order' => null,
                ];
                if ($nextStatus !== $currentStatus->value) {
                    $oldValues['status'] = $currentStatus->value;
                    $newValues['status'] = $nextStatus;
                }

                $this->bookingAudit->record(
                    booking: $locked,
                    eventType: 'rescheduled',
                    actor: $actor,
                    fromStatus: $currentStatus->value,
                    toStatus: $nextStatus,
                    notes: "Reprogramada a {$branch->name} ({$doctorName}) el {$targetDateStr} a las {$newStartTime}.",
                    oldValues: $oldValues,
                    newValues: $newValues,
                    metadata: [
                        'previous_ambulatory_id' => $previousAmbulatoryId,
                        'new_ambulatory_id' => $branch->id,
                        'previous_doctor_id' => $previousDoctorId,
                        'new_doctor_id' => $doctor->id,
                        'previous_date' => $previousDate,
                        'new_date' => $targetDateStr,
                        'previous_time' => $previousTime,
                        'new_time' => $newStartTime,
                        'new_slot_id' => $newSlot->id,
                    ],
                    source: 'assistance_dashboard',
                );

                $refreshed = $locked->refresh();

                $this->appointmentNotifications->notifyEvent(
                    $refreshed,
                    AppointmentNotificationEvent::Rescheduled,
                    [
                        'previous_date' => $previousDate,
                        'previous_time' => $previousTime,
                        'new_date' => $targetDateStr,
                        'new_time' => $newStartTime,
                        'new_queue_number' => $newQueueNumber,
                    ],
                );

                return $refreshed;
            });
        } catch (ValidationException $exception) {
            $this->auditAndRethrowValidation($booking, $actor, 'reschedule', $exception);
        }
    }

    /**
     * @param  Builder<AppointmentBooking>  $query
     */
    private function applyFacilityScope(Builder $query, User $actor): void
    {
        if ($this->isActingAsSuperuser($actor)) {
            return;
        }

        if ($actor->active_health_center_id !== null) {
            $query->where('health_center_id', $actor->active_health_center_id);
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function assertBookingInActorScope(AppointmentBooking $booking, User $actor, string $action = 'access'): void
    {
        if ($this->isActingAsSuperuser($actor)) {
            return;
        }

        if (
            $actor->active_health_center_id !== null
            && $booking->health_center_id !== null
            && (int) $booking->health_center_id !== (int) $actor->active_health_center_id
        ) {
            $reason = 'No tienes permiso para gestionar citas de otro centro de salud.';
            $this->bookingAudit->recordDeniedAccess(
                booking: $booking,
                actor: $actor,
                action: $action,
                reason: $reason,
                source: 'assistance_dashboard',
            );

            throw new AuthorizationException($reason);
        }
    }

    /**
     * Persist a rejected action audit outside any rolled-back transaction and rethrow.
     *
     * @throws ValidationException
     */
    private function auditAndRethrowValidation(
        AppointmentBooking $booking,
        User $actor,
        string $action,
        ValidationException $exception,
    ): never {
        $messages = $exception->errors();
        $firstField = array_key_first($messages);
        $firstMessage = ($firstField !== null && isset($messages[$firstField][0]))
            ? (string) $messages[$firstField][0]
            : $exception->getMessage();

        $this->bookingAudit->recordRejectedAction(
            booking: $booking,
            actor: $actor,
            action: $action,
            reason: $firstMessage,
            metadata: ['errors' => $messages],
            source: 'assistance_dashboard',
        );

        throw $exception;
    }

    /**
     * @return list<string>
     */
    private function dashboardCardRelations(): array
    {
        return [
            'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,gender,birth_date,photo_path',
            'doctor:id,user_id,professional_prefix',
            'doctor.user:id,name',
            'doctor.user.usersProfile:id,user_id,first_name,last_name,gender,photo_path',
            'specialty:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'appointmentSlot.schedule:id,patients_per_hour,doctor_id,start_date,end_date,start_time,end_time,is_active',
            'appointmentSlot.facilitySpace:id,name,code',
            'appointmentSlot.consultingRoom:id,name,code',
        ];
    }

    /**
     * @return list<string>
     */
    private function layeredHomeRelations(): array
    {
        return [
            'patient:id,name,email',
            'patient.usersProfile:id,user_id,first_name,last_name,nacionality,dni,gender,birth_date,photo_path,phone_mobile,state_id,municipality_id,address',
            'bookedBy:id,name',
            'bookedBy.usersProfile:id,user_id,first_name,last_name,nacionality,dni',
            'doctor:id,user_id,professional_prefix',
            'doctor.user:id,name',
            'doctor.user.usersProfile:id,user_id,first_name,last_name,gender,photo_path',
            'specialty:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'appointmentSlot.schedule:id,patients_per_hour,doctor_id,start_date,end_date,start_time,end_time,is_active',
            'appointmentSlot.facilitySpace:id,name,code',
            'appointmentSlot.consultingRoom:id,name,code',
        ];
    }

    /**
     * @param  Collection<int, AppointmentBooking>  $bookings
     * @return array<int, array{name: string, document: string|null, isMinorDependent: bool}>
     */
    private function buildRepresentativeMap(Collection $bookings): array
    {
        if (! Schema::hasTable('patient_relatives')) {
            return [];
        }

        $patientIds = $bookings
            ->pluck('patient_user_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($patientIds === []) {
            return [];
        }

        /** @var Collection<int, PatientRelative> $relations */
        $relations = PatientRelative::query()
            ->whereIn('relative_user_id', $patientIds)
            ->whereNull('revoked_at')
            ->with([
                'user:id,name',
                'user.usersProfile:id,user_id,first_name,last_name,nacionality,dni',
            ])
            ->get();

        $map = [];
        foreach ($relations as $relation) {
            if ($relation->user === null) {
                continue;
            }

            $repProfile = $relation->user->usersProfile?->first();
            $repName = $this->formatShortPersonName($repProfile, $relation->user->name);
            $repDoc = null;
            if ($repProfile !== null && $repProfile->dni !== null && trim($repProfile->dni) !== '') {
                $prefix = $repProfile->nacionality?->value ?? 'V';
                $repDoc = "{$prefix}-".trim($repProfile->dni);
            }

            $map[(int) $relation->relative_user_id] = [
                'name' => $repName !== '' ? $repName : $relation->user->name,
                'document' => $repDoc,
                'isMinorDependent' => $relation->management_mode === RelativeManagementMode::MinorDependent,
            ];
        }

        return $map;
    }

    /**
     * @param  Collection<int, AppointmentBooking>  $onlineBookings
     * @return Collection<int, NonWorkingDay>
     */
    private function loadRelevantNonWorkingDays(Collection $onlineBookings): Collection
    {
        if (! Schema::hasTable('non_working_days') || $onlineBookings->isEmpty()) {
            return collect();
        }

        $dates = $onlineBookings
            ->map(fn (AppointmentBooking $booking): ?string => $booking->appointment_date?->toDateString())
            ->filter()
            ->unique()
            ->values()
            ->all();

        return NonWorkingDay::query()
            ->where(function (Builder $query) use ($dates): void {
                if ($dates !== []) {
                    $query->whereIn('date', $dates);
                }

                $query->orWhere('is_recurring', true);
            })
            ->get();
    }

    /**
     * @param  Collection<int, NonWorkingDay>  $nonWorkingDays
     * @return array{title: string, typeLabel: string, notes: string|null}|null
     */
    private function resolveDoctorUnavailability(AppointmentBooking $booking, Collection $nonWorkingDays): ?array
    {
        if ($booking->appointment_date === null || $nonWorkingDays->isEmpty()) {
            return null;
        }

        $targetDate = $booking->appointment_date->toDateString();
        $targetMonthDay = $booking->appointment_date->format('m-d');

        /** @var NonWorkingDay|null $match */
        $match = $nonWorkingDays->first(function (NonWorkingDay $nwd) use ($booking, $targetDate, $targetMonthDay): bool {
            if ($nwd->date === null) {
                return false;
            }

            $dateMatches = $nwd->is_recurring
                ? $nwd->date->format('m-d') === $targetMonthDay
                : $nwd->date->toDateString() === $targetDate;

            if (! $dateMatches) {
                return false;
            }

            if ($nwd->doctor_id !== null) {
                return (int) $nwd->doctor_id === (int) $booking->doctor_id;
            }

            if ($nwd->medical_specialty_id !== null) {
                return (int) $nwd->medical_specialty_id === (int) $booking->medical_specialty_id;
            }

            return true;
        });

        if ($match === null) {
            return null;
        }

        return [
            'title' => (string) $match->title,
            'typeLabel' => $match->type->label(),
            'notes' => $match->notes,
        ];
    }

    /**
     * @param  array<int, int>  $dailyCapacityMap
     * @param  array<string, list<array{bookingId: int, order: int}>>  $takenOrdersByGroup
     * @param  array<int, array{name: string, document: string|null, isMinorDependent: bool}>  $representativeMap
     * @param  array{title: string, typeLabel: string, notes: string|null}|null  $doctorUnavailability
     * @return array<string, mixed>
     */
    private function mapLayeredHomeBooking(
        AppointmentBooking $booking,
        array $dailyCapacityMap,
        array $takenOrdersByGroup,
        array $representativeMap,
        CarbonImmutable $clinicNow,
        string $clinicTimezone,
        ?array $doctorUnavailability = null,
        ?string $historyCategory = null,
        ?string $historyEventLabel = null,
        ?string $historyEventDateFormatted = null,
    ): array {
        $card = $this->mapBookingToCard($booking, $dailyCapacityMap, $takenOrdersByGroup);
        $patient = $booking->patient;
        $profile = $patient?->usersProfile?->first();

        [$profileCompletion, $missingFields, $totalProfileFields] = $patient !== null
            ? $this->computeUserProfileCompletion($patient, $profile)
            : [0, [], 13];

        $ageYears = $profile?->birth_date !== null
            ? (int) CarbonImmutable::instance($profile->birth_date)->setTimezone($clinicTimezone)->startOfDay()->diffInYears($clinicNow->startOfDay())
            : null;
        $repEntry = $representativeMap[(int) $booking->patient_user_id] ?? null;
        $isMinor = ($ageYears !== null && $ageYears < 18) || ($repEntry['isMinorDependent'] ?? false);

        $representativeName = null;
        $representativeDocument = null;

        if ($isMinor || ($card['documentId'] ?? '') === 'Sin documento') {
            if ($repEntry !== null) {
                $representativeName = $repEntry['name'];
                $representativeDocument = $repEntry['document'];
            } elseif (
                $booking->bookedBy !== null
                && (int) $booking->booked_by_user_id !== (int) $booking->patient_user_id
            ) {
                $bookedByProfile = $booking->bookedBy->usersProfile?->first();
                $shortBookedBy = $this->formatShortPersonName($bookedByProfile, $booking->bookedBy->name);
                $representativeName = $shortBookedBy !== '' ? $shortBookedBy : $booking->bookedBy->name;

                if ($bookedByProfile !== null && $bookedByProfile->dni !== null && trim($bookedByProfile->dni) !== '') {
                    $prefix = $bookedByProfile->nacionality?->value ?? 'V';
                    $representativeDocument = "{$prefix}-".trim($bookedByProfile->dni);
                }
            }
        }

        return [
            ...$card,
            'patientUserId' => $booking->patient_user_id,
            'isMinor' => $isMinor,
            'representativeName' => $representativeName,
            'representativeDocument' => $representativeDocument,
            'profileCompletion' => $profileCompletion,
            'missingFields' => $missingFields,
            'totalProfileFields' => $totalProfileFields,
            'doctorUnavailability' => $doctorUnavailability,
            'historyCategory' => $historyCategory,
            'historyEventLabel' => $historyEventLabel,
            'historyEventDateFormatted' => $historyEventDateFormatted,
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveClinicDayUtcBounds(string $date): array
    {
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $appTimezone = (string) config('app.timezone', 'UTC');
        $dayStart = CarbonImmutable::parse($date, $clinicTimezone)->startOfDay()->setTimezone($appTimezone);
        $dayEnd = CarbonImmutable::parse($date, $clinicTimezone)->endOfDay()->setTimezone($appTimezone);

        return [$dayStart, $dayEnd];
    }

    /**
     * @return Builder<AppointmentBooking>
     */
    private function buildRescheduledDayQuery(User $actor, string $date): Builder
    {
        $query = AppointmentBooking::query();
        $this->applyFacilityScope($query, $actor);

        if (! Schema::hasColumn('appointment_bookings', 'rescheduled_at')) {
            return $query->whereRaw('1 = 0');
        }

        [$dayStart, $dayEnd] = $this->resolveClinicDayUtcBounds($date);

        return $query
            ->where('status', '!=', AppointmentBookingStatus::Cancelled->value)
            ->whereBetween('rescheduled_at', [$dayStart, $dayEnd]);
    }

    /**
     * @return Builder<AppointmentBooking>
     */
    private function buildCancelledDayQuery(User $actor, string $date): Builder
    {
        $query = AppointmentBooking::query();
        $this->applyFacilityScope($query, $actor);

        $query->where('status', AppointmentBookingStatus::Cancelled->value);

        if (! Schema::hasColumn('appointment_bookings', 'cancelled_at')) {
            return $query->whereDate('appointment_date', $date);
        }

        [$dayStart, $dayEnd] = $this->resolveClinicDayUtcBounds($date);

        return $query->where(static function (Builder $sub) use ($dayStart, $dayEnd, $date): void {
            $sub->whereBetween('cancelled_at', [$dayStart, $dayEnd])
                ->orWhere(static function (Builder $legacy) use ($date): void {
                    $legacy->whereNull('cancelled_at')
                        ->whereDate('appointment_date', $date);
                });
        });
    }

    /**
     * @return Builder<AppointmentBooking>
     */
    private function buildConfirmedTodayQuery(User $actor): Builder
    {
        $query = AppointmentBooking::query();
        $this->applyFacilityScope($query, $actor);

        if (! Schema::hasColumn('appointment_bookings', 'confirmed_at')) {
            return $query->whereRaw('1 = 0');
        }

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $todayStr = CarbonImmutable::now($clinicTimezone)->toDateString();
        [$dayStart, $dayEnd] = $this->resolveClinicDayUtcBounds($todayStr);

        return $query
            ->where('status', '!=', AppointmentBookingStatus::Cancelled->value)
            ->whereNotNull('confirmed_by_user_id')
            ->whereBetween('confirmed_at', [$dayStart, $dayEnd]);
    }

    /**
     * @param  Collection<int, AppointmentBooking>  $bookings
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
    private function computeStageCountsFromCollection(Collection $bookings): array
    {
        $counts = [
            self::STAGE_PENDING_CONFIRMATION => 0,
            self::STAGE_TO_CHECK => 0,
            self::STAGE_PRECONSULTATION => 0,
            self::STAGE_CANCELLED => 0,
            self::STAGE_RESCHEDULED => 0,
            self::STAGE_IN_CONSULTATION => 0,
            self::STAGE_COMPLETED => 0,
        ];

        foreach ($bookings as $booking) {
            foreach (self::VALID_STAGES as $stage) {
                if ($this->matchesStage($booking, $stage)) {
                    $counts[$stage]++;
                }
            }
        }

        return $counts;
    }

    private function matchesStage(AppointmentBooking $booking, string $stage): bool
    {
        $status = (string) $booking->status;

        return match ($stage) {
            self::STAGE_PENDING_CONFIRMATION => in_array($status, [
                'pending',
                AppointmentBookingStatus::PendingConfirmation->value,
            ], true),
            self::STAGE_TO_CHECK => in_array($status, [
                AppointmentBookingStatus::Confirmed->value,
                AppointmentBookingStatus::WaitingAttention->value,
            ], true),
            self::STAGE_PRECONSULTATION => in_array($status, [
                AppointmentBookingStatus::Preconsultation->value,
                AppointmentBookingStatus::ReadyForConsultation->value,
            ], true),
            self::STAGE_CANCELLED => $status === AppointmentBookingStatus::Cancelled->value,
            self::STAGE_RESCHEDULED => $booking->rescheduled_at !== null && $status !== AppointmentBookingStatus::Cancelled->value,
            self::STAGE_IN_CONSULTATION => $status === AppointmentBookingStatus::InConsultation->value,
            self::STAGE_COMPLETED => $status === AppointmentBookingStatus::Completed->value,
            default => false,
        };
    }

    /**
     * @param  Collection<int, AppointmentBooking>  $allDayBookings
     * @return array{
     *     pendingCheckins: int,
     *     inWaitingOrPreconsultation: int,
     *     inConsultation: int,
     *     checkedInWithOrder: int,
     *     checkedInTotal: int,
     *     checkedInWithoutOrder: int,
     *     confirmedTotal: int,
     *     confirmedTodayCount: int,
     *     rescheduledTodayCount: int,
     *     cancelledTodayCount: int,
     *     totalActiveDay: int,
     *     availableRooms: int,
     *     totalRooms: int
     * }
     */
    private function computeKpis(User $actor, string $date, Collection $allDayBookings): array
    {
        $pendingCheckins = 0;
        $inWaitingOrPreconsultation = 0;
        $inConsultation = 0;
        $checkedInTotal = 0;
        $checkedInWithOrder = 0;
        $confirmedTotal = 0;
        $totalActiveDay = 0;
        $occupiedSpaceIds = [];

        foreach ($allDayBookings as $booking) {
            $statusEnum = $booking->statusEnum();
            $status = $statusEnum->value;

            if (
                in_array($status, [
                    AppointmentBookingStatus::PendingConfirmation->value,
                    AppointmentBookingStatus::Confirmed->value,
                    AppointmentBookingStatus::WaitingAttention->value,
                ], true)
                && $booking->checked_in_at === null
            ) {
                $pendingCheckins++;
            }

            if (
                in_array($status, [
                    AppointmentBookingStatus::WaitingAttention->value,
                    AppointmentBookingStatus::Preconsultation->value,
                    AppointmentBookingStatus::ReadyForConsultation->value,
                ], true)
            ) {
                $inWaitingOrPreconsultation++;
            }

            if ($statusEnum === AppointmentBookingStatus::InConsultation) {
                $inConsultation++;
            }

            if (
                in_array($status, [
                    AppointmentBookingStatus::Confirmed->value,
                    AppointmentBookingStatus::WaitingAttention->value,
                    AppointmentBookingStatus::Preconsultation->value,
                    AppointmentBookingStatus::ReadyForConsultation->value,
                    AppointmentBookingStatus::InConsultation->value,
                    AppointmentBookingStatus::Completed->value,
                ], true)
            ) {
                $confirmedTotal++;
            }

            if (
                ! in_array($status, [
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Expired->value,
                    AppointmentBookingStatus::NoShow->value,
                ], true)
            ) {
                $totalActiveDay++;

                if ($booking->checked_in_at !== null) {
                    $checkedInTotal++;
                    if ($booking->arrival_order !== null) {
                        $checkedInWithOrder++;
                    }
                }
            }

            if (
                $status === AppointmentBookingStatus::InConsultation->value
                && $booking->appointmentSlot?->facility_space_id !== null
            ) {
                $occupiedSpaceIds[(int) $booking->appointmentSlot->facility_space_id] = true;
            }
        }

        $confirmedTotal = max($confirmedTotal, $checkedInTotal);

        $spacesQuery = FacilitySpace::query()->bookableForSchedules();

        if (! $this->isActingAsSuperuser($actor) && $actor->active_health_center_id !== null) {
            $centerId = $actor->active_health_center_id;
            $branchId = $actor->active_ambulatory_id;

            $spacesQuery->whereHas('floor.branch', function (Builder $branchQuery) use ($centerId, $branchId): void {
                $branchQuery->where('health_center_id', $centerId);

                if ($branchId !== null) {
                    $branchQuery->where('id', $branchId);
                }
            });
        }

        $spaces = $spacesQuery->get(['id', 'operational_status']);
        $totalRooms = $spaces->count();
        $baseAvailable = $spaces
            ->filter(fn (FacilitySpace $space): bool => $space->operational_status === SpaceOperationalStatus::Available)
            ->count();

        $availableRooms = max(0, min($totalRooms, $baseAvailable - count($occupiedSpaceIds)));

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $clinicTodayStr = CarbonImmutable::now($clinicTimezone)->toDateString();

        return [
            'pendingCheckins' => $pendingCheckins,
            'inWaitingOrPreconsultation' => $inWaitingOrPreconsultation,
            'inConsultation' => $inConsultation,
            'checkedInWithOrder' => $checkedInWithOrder,
            'checkedInTotal' => $checkedInTotal,
            'checkedInWithoutOrder' => max(0, $checkedInTotal - $checkedInWithOrder),
            'confirmedTotal' => $confirmedTotal,
            'confirmedTodayCount' => $this->buildConfirmedTodayQuery($actor)->count(),
            'rescheduledTodayCount' => $this->buildRescheduledDayQuery($actor, $clinicTodayStr)->count(),
            'cancelledTodayCount' => $this->buildCancelledDayQuery($actor, $clinicTodayStr)->count(),
            'totalActiveDay' => $totalActiveDay,
            'availableRooms' => $availableRooms,
            'totalRooms' => $totalRooms,
        ];
    }

    /**
     * Resolve the total number of appointments configured in each doctor's agenda for the given date.
     *
     * @param  Collection<int, AppointmentBooking>  $bookings
     * @return array<int, int>
     */
    private function resolveDailyCapacityMap(Collection $bookings, string $date): array
    {
        $doctorIds = $bookings
            ->pluck('doctor_id')
            ->filter(static fn ($id): bool => $id !== null)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $activeCountsByDoctor = [];
        $maxOrderByDoctor = [];
        foreach ($bookings as $booking) {
            if (
                $booking->doctor_id === null
                || in_array((string) $booking->status, [
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Expired->value,
                ], true)
            ) {
                continue;
            }

            $doctorId = (int) $booking->doctor_id;
            $activeCountsByDoctor[$doctorId] = ($activeCountsByDoctor[$doctorId] ?? 0) + 1;
            if ($booking->arrival_order !== null) {
                $maxOrderByDoctor[$doctorId] = max($maxOrderByDoctor[$doctorId] ?? 0, (int) $booking->arrival_order);
            }
        }

        $slotTotalsByDoctor = [];
        $doctorsMissingSlots = $doctorIds;

        if ($doctorIds !== []) {
            $slotRows = AppointmentSlot::query()
                ->whereIn('doctor_id', $doctorIds)
                ->whereDate('slot_date', $date)
                ->where('slot_type', SlotType::Attention->value)
                ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
                ->where('capacity', '>', 0)
                ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
                ->selectRaw('doctor_id, SUM(capacity) AS total_capacity')
                ->groupBy('doctor_id')
                ->get();

            foreach ($slotRows as $row) {
                $docId = (int) $row->doctor_id;
                $total = (int) $row->total_capacity;
                if ($total > 0) {
                    $slotTotalsByDoctor[$docId] = $total;
                }
            }

            $doctorsMissingSlots = array_values(array_diff($doctorIds, array_keys($slotTotalsByDoctor)));
        }

        $schedulesByDoctor = collect();
        if ($doctorsMissingSlots !== []) {
            $schedulesByDoctor = AppointmentSchedule::query()
                ->whereIn('doctor_id', $doctorsMissingSlots)
                ->where('is_active', true)
                ->whereDate('start_date', '<=', $date)
                ->whereDate('end_date', '>=', $date)
                ->get(['doctor_id', 'patients_per_hour', 'start_time', 'end_time', 'break_start_time', 'break_end_time', 'work_days'])
                ->groupBy('doctor_id');
        }

        $dayOfWeek = CarbonImmutable::parse($date)->dayOfWeekIso;
        $capacityByDoctor = [];

        foreach ($doctorIds as $doctorId) {
            if (isset($slotTotalsByDoctor[$doctorId])) {
                $resolved = $slotTotalsByDoctor[$doctorId];
            } else {
                $scheduleTotal = $this->computeScheduleDailyCapacity(
                    $schedulesByDoctor->get($doctorId, collect()),
                    $dayOfWeek,
                );
                $resolved = $scheduleTotal > 0 ? $scheduleTotal : self::DEFAULT_DAILY_CAPACITY;
            }

            $capacityByDoctor[$doctorId] = max(
                $resolved,
                $activeCountsByDoctor[$doctorId] ?? 0,
                $maxOrderByDoctor[$doctorId] ?? 0,
            );
        }

        $map = [];
        foreach ($bookings as $booking) {
            $map[$booking->id] = $booking->doctor_id !== null
                ? ($capacityByDoctor[(int) $booking->doctor_id] ?? self::DEFAULT_DAILY_CAPACITY)
                : self::DEFAULT_DAILY_CAPACITY;
        }

        return $map;
    }

    private function resolveSingleBookingDailyCapacity(AppointmentBooking $booking): int
    {
        if ($booking->doctor_id === null || $booking->appointment_date === null) {
            return self::DEFAULT_DAILY_CAPACITY;
        }

        $doctorId = (int) $booking->doctor_id;
        $dateStr = $booking->appointment_date->toDateString();

        $activeCount = AppointmentBooking::query()
            ->where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $dateStr)
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->count();

        $maxAssignedOrder = (int) AppointmentBooking::query()
            ->where('doctor_id', $doctorId)
            ->whereDate('appointment_date', $dateStr)
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->max('arrival_order');

        $slotTotal = (int) AppointmentSlot::query()
            ->where('doctor_id', $doctorId)
            ->whereDate('slot_date', $dateStr)
            ->where('slot_type', SlotType::Attention->value)
            ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
            ->where('capacity', '>', 0)
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->sum('capacity');

        if ($slotTotal > 0) {
            return max($slotTotal, $activeCount, $maxAssignedOrder);
        }

        $schedules = AppointmentSchedule::query()
            ->where('doctor_id', $doctorId)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $dateStr)
            ->whereDate('end_date', '>=', $dateStr)
            ->get(['patients_per_hour', 'start_time', 'end_time', 'break_start_time', 'break_end_time', 'work_days']);

        $dayOfWeek = CarbonImmutable::parse($dateStr)->dayOfWeekIso;
        $scheduleTotal = $this->computeScheduleDailyCapacity($schedules, $dayOfWeek);
        $resolved = $scheduleTotal > 0 ? $scheduleTotal : self::DEFAULT_DAILY_CAPACITY;

        return max($resolved, $activeCount, $maxAssignedOrder);
    }

    /**
     * @param  Collection<int, AppointmentSchedule>  $schedules
     */
    private function computeScheduleDailyCapacity(Collection $schedules, int $dayOfWeekIso): int
    {
        $total = 0;

        foreach ($schedules as $schedule) {
            $workDays = is_array($schedule->work_days) ? $schedule->work_days : [];
            if ($workDays !== [] && ! in_array($dayOfWeekIso, array_map('intval', $workDays), true)) {
                continue;
            }

            $patientsPerHour = (int) $schedule->patients_per_hour;
            if ($patientsPerHour <= 0) {
                continue;
            }

            $startMinutes = $this->timeToMinutes($schedule->start_time);
            $endMinutes = $this->timeToMinutes($schedule->end_time);

            if ($startMinutes === null || $endMinutes === null || $endMinutes <= $startMinutes) {
                continue;
            }

            $activeMinutes = $endMinutes - $startMinutes;
            $breakStart = $this->timeToMinutes($schedule->break_start_time);
            $breakEnd = $this->timeToMinutes($schedule->break_end_time);

            if ($breakStart !== null && $breakEnd !== null && $breakEnd > $breakStart) {
                $overlapStart = max($startMinutes, $breakStart);
                $overlapEnd = min($endMinutes, $breakEnd);
                if ($overlapEnd > $overlapStart) {
                    $activeMinutes -= ($overlapEnd - $overlapStart);
                }
            }

            if ($activeMinutes > 0) {
                $total += (int) floor(($activeMinutes / 60) * $patientsPerHour);
            }
        }

        return $total;
    }

    private function timeToMinutes(?string $time): ?int
    {
        if ($time === null || trim($time) === '') {
            return null;
        }

        if (preg_match('/^(\d{1,2}):(\d{2})/', trim($time), $matches) !== 1) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    /**
     * Group taken arrival orders by doctor across the entire day (excluding cancelled/expired bookings).
     *
     * @param  Collection<int, AppointmentBooking>  $bookings
     * @return array<string, list<array{bookingId: int, order: int}>>
     */
    private function buildTakenOrdersByGroup(Collection $bookings): array
    {
        $groups = [];

        foreach ($bookings as $booking) {
            if (
                $booking->doctor_id === null
                || $booking->arrival_order === null
                || in_array((string) $booking->status, [
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Expired->value,
                ], true)
            ) {
                continue;
            }

            $key = (string) $booking->doctor_id;
            $groups[$key][] = [
                'bookingId' => $booking->id,
                'order' => (int) $booking->arrival_order,
            ];
        }

        return $groups;
    }

    /**
     * @param  array<int, int>  $dailyCapacityMap
     * @param  array<string, list<array{bookingId: int, order: int}>>  $takenOrdersByGroup
     * @return array<string, mixed>
     */
    private function mapBookingToCard(
        AppointmentBooking $booking,
        array $dailyCapacityMap,
        array $takenOrdersByGroup,
    ): array {
        $statusEnum = $booking->statusEnum();
        $slotHour = $booking->arrival_order_slot_hour
            ?? AppointmentBooking::extractSlotHour($booking->appointment_time);
        $groupKey = $booking->doctor_id !== null
            ? (string) $booking->doctor_id
            : null;

        $takenOrders = [];
        if ($groupKey !== null && isset($takenOrdersByGroup[$groupKey])) {
            foreach ($takenOrdersByGroup[$groupKey] as $entry) {
                if ($entry['bookingId'] !== $booking->id) {
                    $takenOrders[] = $entry['order'];
                }
            }
            sort($takenOrders);
            $takenOrders = array_values(array_unique($takenOrders));
        }

        $badge = $this->resolveStatusBadge($booking, $statusEnum);
        $profile = $booking->patient?->usersProfile?->first();
        $patientPhotoUrl = $profile?->photo_url;
        $doctorProfile = $booking->doctor?->user?->usersProfile?->first();
        $doctorPhotoUrl = $doctorProfile?->photo_url;
        $documentId = 'Sin documento';

        if ($profile !== null && $profile->dni !== null && trim($profile->dni) !== '') {
            $prefix = $profile->nacionality?->value ?? 'V';
            $documentId = "{$prefix}-".trim($profile->dni);
        }

        $roomLabel = $booking->appointmentSlot?->facilitySpace?->name
            ?? $booking->appointmentSlot?->consultingRoom?->name
            ?? $booking->appointmentSlot?->consulting_room
            ?? $booking->outpatient_location
            ?? 'Por asignar';

        $isTerminal = $statusEnum->isTerminal();
        $isCheckedIn = $booking->checked_in_at !== null;
        $inToCheckStage = in_array($statusEnum, self::TO_CHECK_STATUSES, true);
        $inCallableStage = in_array($statusEnum, self::CALLABLE_STATUSES, true);
        $hasPendingCall = $booking->called_at !== null
            && ($booking->deferred_at === null || $booking->called_at->gt($booking->deferred_at));
        $canToggleCheckIn = $inToCheckStage;
        $canSendToPreconsultation = $isCheckedIn && $inToCheckStage;

        $shift = $this->resolveShift($booking->appointment_time);
        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $patientFullName = $booking->patient?->name ?? 'Paciente';
        $patientShortName = $this->formatShortPersonName($profile, $patientFullName);
        $doctorFullName = $booking->doctor?->user?->name ?? $booking->doctor_name ?? 'Médico por asignar';
        $doctorDisplayName = $this->formatDoctorDisplayName($booking);
        $appointmentDateFormatted = $booking->appointment_date?->format('d/m/Y');

        return [
            'id' => $booking->id,
            'code' => (string) $booking->code,
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentDateFormatted' => $appointmentDateFormatted,
            'appointmentTime' => substr((string) $booking->appointment_time, 0, 5),
            'formattedTime' => $this->formatTime12h($booking->appointment_time),
            'shiftPeriod' => $shift['period'],
            'shiftLabel' => $shift['label'],
            'slotHour' => $slotHour,
            'status' => $statusEnum->value,
            'statusBadge' => $badge,
            'patientName' => $patientShortName !== '' ? $patientShortName : $patientFullName,
            'patientFullName' => $patientFullName,
            'patientPhotoUrl' => $patientPhotoUrl,
            'patientGender' => $profile?->gender?->value,
            'patientGenderLabel' => $profile?->gender?->label(),
            'patientAgeLabel' => $this->formatPatientAge($profile?->birth_date, $clinicTimezone),
            'documentId' => $documentId,
            'specialtyName' => $booking->specialty?->name ?? $booking->specialty_name ?? 'Especialidad',
            'doctorId' => $booking->doctor_id,
            'doctorName' => $doctorDisplayName,
            'doctorFullName' => $doctorFullName,
            'doctorPhotoUrl' => $doctorPhotoUrl,
            'roomLabel' => $roomLabel,
            'healthCenterId' => $booking->health_center_id,
            'healthCenterName' => $booking->healthCenter?->name ?? $booking->outpatient_center,
            'ambulatoryId' => $booking->ambulatory_id,
            'branchName' => $booking->ambulatory?->name ?? $booking->outpatient_location,
            'consultationReason' => $booking->consultation_reason,
            'arrivalOrder' => $booking->arrival_order,
            'dailyCapacity' => $dailyCapacityMap[$booking->id] ?? self::DEFAULT_DAILY_CAPACITY,
            'takenArrivalOrders' => $takenOrders,
            'isCheckedIn' => $isCheckedIn,
            'checkedInAt' => $booking->checked_in_at?->toIso8601String(),
            'callCount' => (int) ($booking->call_count ?? 0),
            'calledAt' => $booking->called_at?->toIso8601String(),
            'isCalled' => $hasPendingCall,
            'isDeferred' => $booking->deferred_at !== null,
            'deferredAt' => $booking->deferred_at?->toIso8601String(),
            'deferredCount' => (int) ($booking->deferred_count ?? 0),
            'isRescheduled' => $booking->rescheduled_at !== null,
            'rescheduledAt' => $booking->rescheduled_at?->toIso8601String(),
            'rescheduledDateFormatted' => $booking->rescheduled_at !== null
                ? CarbonImmutable::instance($booking->rescheduled_at)->setTimezone($clinicTimezone)->format('d/m/Y')
                : null,
            'confirmedAt' => $booking->confirmed_at?->toIso8601String(),
            'confirmedDateFormatted' => $booking->confirmed_at !== null
                ? CarbonImmutable::instance($booking->confirmed_at)->setTimezone($clinicTimezone)->format('d/m/Y')
                : null,
            'cancelledAt' => $booking->cancelled_at?->toIso8601String(),
            'cancelledDateFormatted' => $booking->cancelled_at !== null
                ? CarbonImmutable::instance($booking->cancelled_at)->setTimezone($clinicTimezone)->format('d/m/Y')
                : null,
            'canConfirm' => $statusEnum === AppointmentBookingStatus::PendingConfirmation,
            'canToggleCheckIn' => $canToggleCheckIn,
            'canSendToPreconsultation' => $canSendToPreconsultation,
            'canCallPatient' => $inCallableStage && $booking->arrival_order !== null,
            'canMarkDeferred' => $inCallableStage && $booking->arrival_order !== null && $hasPendingCall,
            'canReschedule' => ! $isTerminal && $booking->health_center_id !== null && $booking->medical_specialty_id !== null,
            'canCancel' => ! $isTerminal,
            'canAssignArrivalOrder' => $inToCheckStage && $booking->arrival_order === null && $booking->doctor_id !== null && $booking->appointment_date !== null,
        ];
    }

    /**
     * @return array{label: string, tone: 'neutral'|'warning'|'primary'|'success'|'danger', category: string}
     */
    private function resolveStatusBadge(AppointmentBooking $booking, AppointmentBookingStatus $status): array
    {
        return match ($status) {
            AppointmentBookingStatus::PendingConfirmation => [
                'label' => 'Por confirmar',
                'tone' => 'neutral',
                'category' => 'pending_arrival',
            ],
            AppointmentBookingStatus::Confirmed => [
                'label' => $booking->checked_in_at !== null ? 'Admitido' : 'Confirmada',
                'tone' => $booking->checked_in_at !== null ? 'primary' : 'neutral',
                'category' => $booking->checked_in_at !== null ? 'checked_in' : 'confirmed',
            ],
            AppointmentBookingStatus::WaitingAttention => [
                'label' => 'Admitido',
                'tone' => 'primary',
                'category' => 'checked_in',
            ],
            AppointmentBookingStatus::Preconsultation,
            AppointmentBookingStatus::ReadyForConsultation => [
                'label' => 'En triaje',
                'tone' => 'success',
                'category' => 'in_triage',
            ],
            AppointmentBookingStatus::InConsultation => [
                'label' => 'En consulta',
                'tone' => 'primary',
                'category' => 'in_consultation',
            ],
            AppointmentBookingStatus::Completed => [
                'label' => 'Finalizada',
                'tone' => 'success',
                'category' => 'completed',
            ],
            AppointmentBookingStatus::Cancelled => [
                'label' => 'Cancelada',
                'tone' => 'danger',
                'category' => 'cancelled',
            ],
            AppointmentBookingStatus::NoShow => [
                'label' => 'No asistió',
                'tone' => 'danger',
                'category' => 'no_show',
            ],
            AppointmentBookingStatus::Expired => [
                'label' => 'Expirada',
                'tone' => 'neutral',
                'category' => 'expired',
            ],
        };
    }

    /**
     * @return array{period: 'morning'|'afternoon', label: string}
     */
    private function resolveShift(?string $rawTime): array
    {
        if ($rawTime === null || trim($rawTime) === '') {
            return [
                'period' => 'morning',
                'label' => 'Jornada Mañana',
            ];
        }

        $trimmed = substr(trim($rawTime), 0, 5);
        $parsed = CarbonImmutable::createFromFormat('H:i', $trimmed);
        $hour = $parsed !== false
            ? $parsed->hour
            : (int) substr($trimmed, 0, 2);

        if ($hour >= 12) {
            return [
                'period' => 'afternoon',
                'label' => 'Jornada Tarde',
            ];
        }

        return [
            'period' => 'morning',
            'label' => 'Jornada Mañana',
        ];
    }

    private function formatShortPersonName(
        ?UsersProfile $profile,
        ?string $fallbackName,
        bool $stripMedicalPrefix = false,
    ): string {
        if ($profile !== null) {
            $firstRaw = trim((string) ($profile->first_name ?? ''));
            $lastRaw = trim((string) ($profile->last_name ?? ''));

            if ($firstRaw !== '' && $lastRaw !== '') {
                $firstTokens = preg_split('/\s+/', $firstRaw) ?: [];
                $lastTokens = preg_split('/\s+/', $lastRaw) ?: [];
                $firstWord = $firstTokens[0] ?? '';
                $lastWord = $lastTokens[0] ?? '';

                return trim("{$firstWord} {$lastWord}");
            }
        }

        $clean = trim((string) ($fallbackName ?? ''));
        if ($clean === '') {
            return '';
        }

        if ($stripMedicalPrefix) {
            $clean = trim((string) preg_replace(
                '/^(?:dr\.?|dra\.?|lic\.?|licda\.?|od\.?|bioan\.?|t\.?\s*s\.?\s*u\.?|msc\.?|esp\.?)\s+/iu',
                '',
                $clean,
            ));
        }

        $tokens = preg_split('/\s+/', $clean) ?: [];
        $count = count($tokens);

        if ($count === 0) {
            return '';
        }

        if ($count === 1) {
            return $tokens[0];
        }

        if ($count >= 4) {
            return trim("{$tokens[0]} {$tokens[2]}");
        }

        return trim("{$tokens[0]} {$tokens[1]}");
    }

    private function formatDoctorLabel(Doctor $doctor): string
    {
        $doctorProfile = $doctor->user?->usersProfile?->first();
        $shortName = $this->formatShortPersonName($doctorProfile, $doctor->user?->name, stripMedicalPrefix: true);

        if ($shortName === '') {
            return 'Médico';
        }

        $prefix = $doctor->resolvedPrefix($doctorProfile);

        return "{$prefix} {$shortName}";
    }

    private function formatDoctorDisplayName(AppointmentBooking $booking): string
    {
        $doctor = $booking->doctor;
        $doctorProfile = $doctor?->user?->usersProfile?->first();
        $rawName = $doctor?->user?->name ?? $booking->doctor_name;
        $shortName = $this->formatShortPersonName($doctorProfile, $rawName, stripMedicalPrefix: true);

        if ($shortName === '') {
            return 'Médico por asignar';
        }

        $prefix = $doctor !== null ? $doctor->resolvedPrefix($doctorProfile) : 'Dr.';

        return "{$prefix} {$shortName}";
    }

    /**
     * @return array{0: int, 1: list<string>, 2: int}
     */
    private function computeUserProfileCompletion(User $user, ?UsersProfile $profile): array
    {
        $fields = [
            'name' => ['value' => $user->name, 'label' => 'Nombre'],
            'email' => ['value' => $user->email, 'label' => 'Correo electrónico'],
            'photo_path' => ['value' => $profile?->photo_path, 'label' => 'Fotografía'],
            'first_name' => ['value' => $profile?->first_name, 'label' => 'Nombres'],
            'last_name' => ['value' => $profile?->last_name, 'label' => 'Apellidos'],
            'nacionality' => ['value' => $profile?->nacionality, 'label' => 'Nacionalidad'],
            'dni' => ['value' => $profile?->dni, 'label' => 'Número de documento'],
            'birth_date' => ['value' => $profile?->birth_date, 'label' => 'Fecha de nacimiento'],
            'gender' => ['value' => $profile?->gender, 'label' => 'Género'],
            'phone_mobile' => ['value' => $profile?->phone_mobile, 'label' => 'Teléfono móvil'],
            'state_id' => ['value' => $profile?->state_id, 'label' => 'Estado'],
            'municipality_id' => ['value' => $profile?->municipality_id, 'label' => 'Municipio'],
            'address' => ['value' => $profile?->address, 'label' => 'Dirección'],
        ];

        $missing = [];

        foreach ($fields as $entry) {
            $value = $entry['value'];

            if ($value === null || (is_string($value) && trim($value) === '')) {
                $missing[] = $entry['label'];
            }
        }

        $total = count($fields);
        $filled = $total - count($missing);
        $percentage = (int) round(($filled / $total) * 100);

        return [$percentage, $missing, $total];
    }

    private function formatPatientAge(?CarbonInterface $birthDate, string $clinicTimezone): ?string
    {
        if ($birthDate === null) {
            return null;
        }

        $today = CarbonImmutable::now($clinicTimezone)->startOfDay();
        $birth = CarbonImmutable::instance($birthDate)->startOfDay();

        if ($birth->gt($today)) {
            return null;
        }

        $years = (int) $birth->diffInYears($today);
        if ($years >= 1) {
            return $years === 1 ? '1 año' : "{$years} años";
        }

        $months = (int) $birth->diffInMonths($today);
        if ($months >= 1) {
            return $months === 1 ? '1 mes' : "{$months} meses";
        }

        return '< 1 mes';
    }

    private function formatTime12h(?string $rawTime): string
    {
        if ($rawTime === null || trim($rawTime) === '') {
            return '--:--';
        }

        $trimmed = substr(trim($rawTime), 0, 5);
        $parsed = CarbonImmutable::createFromFormat('H:i', $trimmed);

        if ($parsed === false) {
            return $trimmed;
        }

        return $parsed->format('h:i A');
    }

    private function isActingAsSuperuser(User $actor): bool
    {
        $activeRole = $actor->activeRole ?? $actor->primaryRole();

        return $activeRole?->slug === Role::SUPERUSER_SLUG;
    }

    private function resolveActorRoleSlug(User $actor): ?string
    {
        return $actor->activeRole?->slug ?? $actor->primaryRole()?->slug;
    }
}
