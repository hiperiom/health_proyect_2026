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

        $hasRescheduledAt = Schema::hasColumn('appointment_bookings', 'rescheduled_at');
        $rescheduledExpression = $hasRescheduledAt
            ? 'SUM(CASE WHEN rescheduled_at IS NOT NULL AND status != ? THEN 1 ELSE 0 END) AS rescheduled, '
            : 'SUM(CASE WHEN 1 = 0 AND status != ? THEN 1 ELSE 0 END) AS rescheduled, ';

        $row = $baseQuery
            ->selectRaw(
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS pending_confirmation, '.
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS to_check, '.
                'SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS preconsultation, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS cancelled, '.
                $rescheduledExpression.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS in_consultation, '.
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed',
                [
                    'pending',
                    AppointmentBookingStatus::PendingConfirmation->value,
                    AppointmentBookingStatus::Confirmed->value,
                    AppointmentBookingStatus::WaitingAttention->value,
                    AppointmentBookingStatus::Preconsultation->value,
                    AppointmentBookingStatus::ReadyForConsultation->value,
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::InConsultation->value,
                    AppointmentBookingStatus::Completed->value,
                ],
            )
            ->first();

        return [
            self::STAGE_PENDING_CONFIRMATION => (int) ($row->pending_confirmation ?? 0),
            self::STAGE_TO_CHECK => (int) ($row->to_check ?? 0),
            self::STAGE_PRECONSULTATION => (int) ($row->preconsultation ?? 0),
            self::STAGE_CANCELLED => (int) ($row->cancelled ?? 0),
            self::STAGE_RESCHEDULED => (int) ($row->rescheduled ?? 0),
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
            ->with([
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
            ])
            ->orderBy('appointment_time')
            ->orderBy('id');

        $this->applyFacilityScope($allDayQuery, $actor);

        /** @var Collection<int, AppointmentBooking> $allDayBookings */
        $allDayBookings = $allDayQuery->get();

        $stageCounts = $this->computeStageCountsFromCollection($allDayBookings);
        $kpis = $this->computeKpis($actor, $date, $allDayBookings);

        $dailyCapacityMap = $this->resolveDailyCapacityMap($allDayBookings, $date);
        $takenOrdersByGroup = $this->buildTakenOrdersByGroup($allDayBookings);

        $filteredBookings = $normalizedStage === null
            ? $allDayBookings
            : $allDayBookings->filter(fn (AppointmentBooking $booking): bool => $this->matchesStage($booking, $normalizedStage))->values();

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
            'facilityContext' => [
                'healthCenterName' => $actor->activeHealthCenter?->name,
                'branchName' => $actor->activeAmbulatory?->name,
            ],
        ];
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

        $booking->unsetRelation('statusHistories');
        $booking->loadMissing([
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
            'statusHistories.changedBy:id,name',
        ]);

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

        $statusHistories = $booking->statusHistories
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
            ->all();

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
            'statusHistories' => $statusHistories,
        ];
    }

    public function getRescheduleOptions(AppointmentBooking $booking, User $actor): array
    {
        $this->assertBookingInActorScope($booking, $actor);

        $booking->loadMissing([
            'patient:id,name',
            'healthCenter:id,name',
            'ambulatory:id,name',
            'specialty:id,name',
            'doctor.user:id,name',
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
            'doctorName' => $booking->doctor?->user?->name ?? $booking->doctor_name,
            'appointmentDate' => $booking->appointment_date?->toDateString(),
            'appointmentTime' => $booking->appointment_time,
            'appointmentModality' => $modality,
        ];

        if ($booking->statusEnum()->isTerminal()) {
            return [
                'canReschedule' => false,
                'reason' => "No se puede reprogramar una cita en estado «{$booking->statusEnum()->label()}».",
                'booking' => $basePayload,
                'branches' => [],
            ];
        }

        if ($booking->health_center_id === null || $booking->medical_specialty_id === null) {
            return [
                'canReschedule' => false,
                'reason' => 'La cita no tiene centro de salud o especialidad vinculada para reprogramar.',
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
                    'name' => $doctor->user?->name ?? 'Médico',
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

        $today = CarbonImmutable::today();
        $windowStart = $month !== null && preg_match('/^\d{4}-\d{2}$/', $month) === 1
            ? CarbonImmutable::createFromFormat('Y-m', $month)->startOfMonth()
            : $today;

        if ($windowStart->lessThan($today)) {
            $windowStart = $today;
        }

        $windowEnd = $month !== null && preg_match('/^\d{4}-\d{2}$/', $month) === 1
            ? $windowStart->endOfMonth()
            : $today->addDays(45);

        $slots = AppointmentSlot::query()
            ->where('health_center_id', $booking->health_center_id)
            ->where('ambulatory_id', $branch->id)
            ->where('medical_specialty_id', $booking->medical_specialty_id)
            ->where('doctor_id', $doctor->id)
            ->whereDate('slot_date', '>=', $windowStart->toDateString())
            ->whereDate('slot_date', '<=', $windowEnd->toDateString())
            ->where('slot_type', SlotType::Attention->value)
            ->where('visibility', SlotVisibility::Public->value)
            ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
            ->where('capacity', '>', 0)
            ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
            ->with(['facilitySpace:id,name,code', 'consultingRoom:id,name,code'])
            ->orderBy('slot_date')
            ->orderBy('start_time')
            ->orderBy('queue_number')
            ->get();

        if ($slots->isEmpty()) {
            return ['days' => []];
        }

        $blockedDates = NonWorkingDay::query()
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

        $otherBookings = AppointmentBooking::query()
            ->where('id', '!=', $booking->id)
            ->where('doctor_id', $doctor->id)
            ->whereDate('appointment_date', '>=', $windowStart->toDateString())
            ->whereDate('appointment_date', '<=', $windowEnd->toDateString())
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->get(['appointment_slot_id']);

        $occupiedCounts = [];
        foreach ($otherBookings as $other) {
            if ($other->appointment_slot_id !== null) {
                $occupiedCounts[$other->appointment_slot_id] = ($occupiedCounts[$other->appointment_slot_id] ?? 0) + 1;
            }
        }

        $daysMap = [];
        foreach ($slots as $slot) {
            if ($slot->slot_date === null) {
                continue;
            }

            if ($booking->appointment_slot_id !== null && $slot->id === $booking->appointment_slot_id) {
                continue;
            }

            $dateIso = $slot->slot_date->toDateString();
            $parsedDate = CarbonImmutable::parse($dateIso);

            $isBlocked = $blockedDates->contains(fn (NonWorkingDay $nwd): bool => $nwd->date !== null && (
                $nwd->date->toDateString() === $dateIso
                || ($nwd->is_recurring && $nwd->date->format('m-d') === $parsedDate->format('m-d'))
            ));

            if ($isBlocked) {
                continue;
            }

            $occupied = $occupiedCounts[$slot->id] ?? 0;
            if ($slot->status !== SlotStatus::Available || $occupied >= (int) $slot->capacity) {
                continue;
            }

            $startTime = substr((string) $slot->start_time, 0, 5);
            $endTime = substr((string) $slot->end_time, 0, 5);

            if (! isset($daysMap[$dateIso])) {
                $localized = $parsedDate->locale('es');
                $daysMap[$dateIso] = [
                    'dateIso' => $dateIso,
                    'dayShort' => ucfirst(mb_substr($localized->isoFormat('ddd'), 0, 3)),
                    'dayNumber' => (int) $localized->day,
                    'monthShort' => ucfirst(str_replace('.', '', $localized->isoFormat('MMM'))),
                    'fullLabel' => ucfirst($localized->isoFormat('dddd D [de] MMMM')),
                    'availableSpots' => 0,
                    'slots' => [],
                ];
            }

            $daysMap[$dateIso]['availableSpots'] += max(1, (int) $slot->capacity - $occupied);
            $daysMap[$dateIso]['slots'][] = [
                'slotId' => $slot->id,
                'startTime' => $startTime,
                'endTime' => $endTime,
                'formattedTime' => $this->formatTime12h($startTime),
                'consultingRoom' => $slot->facilitySpace?->name
                    ?? $slot->consultingRoom?->name
                    ?? $slot->consulting_room,
                'queueNumber' => $slot->queue_number,
            ];
        }

        ksort($daysMap);

        return [
            'days' => array_values($daysMap),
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

                $parsedTargetDate = CarbonImmutable::parse($targetDate);
                $targetDateStr = $parsedTargetDate->toDateString();

                if ($targetDateStr < CarbonImmutable::today()->toDateString()) {
                    throw ValidationException::withMessages([
                        'appointment_date' => 'No puedes reprogramar una cita hacia una fecha pasada.',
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
                    ->orderBy('start_time')
                    ->orderBy('queue_number')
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
                    ->get(['appointment_slot_id']);

                $occupiedBySlot = [];
                foreach ($otherBookings as $other) {
                    if ($other->appointment_slot_id !== null) {
                        $occupiedBySlot[$other->appointment_slot_id] = ($occupiedBySlot[$other->appointment_slot_id] ?? 0) + 1;
                    }
                }

                $normalizedTargetTime = $targetTime !== null ? substr(trim($targetTime), 0, 5) : null;

                /** @var AppointmentSlot|null $newSlot */
                $newSlot = $candidateSlots->first(function (AppointmentSlot $candidate) use ($targetSlotId, $normalizedTargetTime, $occupiedBySlot, $locked): bool {
                    if ($candidate->status !== SlotStatus::Available) {
                        return false;
                    }

                    if ($targetSlotId !== null && $candidate->id !== $targetSlotId) {
                        return false;
                    }

                    if ($targetSlotId === null && $normalizedTargetTime !== null && substr((string) $candidate->start_time, 0, 5) !== $normalizedTargetTime) {
                        return false;
                    }

                    if ($locked->appointment_slot_id !== null && $candidate->id === $locked->appointment_slot_id) {
                        return false;
                    }

                    $occupied = $occupiedBySlot[$candidate->id] ?? 0;

                    return $occupied < (int) $candidate->capacity;
                });

                if ($newSlot === null) {
                    throw ValidationException::withMessages([
                        'appointment_slot_id' => 'No hay turnos disponibles para la sucursal, médico, fecha y hora seleccionados.',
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

                if ($resetCheckIn) {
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

        return [
            'pendingCheckins' => $pendingCheckins,
            'inWaitingOrPreconsultation' => $inWaitingOrPreconsultation,
            'inConsultation' => $inConsultation,
            'checkedInWithOrder' => $checkedInWithOrder,
            'checkedInTotal' => $checkedInTotal,
            'checkedInWithoutOrder' => max(0, $checkedInTotal - $checkedInWithOrder),
            'confirmedTotal' => $confirmedTotal,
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
        $requestedAtFormatted = $booking->created_at !== null
            ? CarbonImmutable::parse($booking->created_at)->setTimezone($clinicTimezone)->format('d/m/Y')
            : null;

        return [
            'id' => $booking->id,
            'code' => (string) $booking->code,
            'appointmentDate' => $booking->appointment_date?->toDateString(),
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
            'requestedAtFormatted' => $requestedAtFormatted,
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
