<?php

declare(strict_types=1);

namespace App\Services\Appointments;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Contracts\AppointmentBookingRegistrationServiceInterface;
use App\Contracts\AppointmentLifecycleServiceInterface;
use App\Contracts\AppointmentNotificationServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentModality;
use App\Enums\AppointmentNotificationEvent;
use App\Enums\SlotStatus;
use App\Enums\SlotType;
use App\Enums\SlotVisibility;
use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\AppointmentSlot;
use App\Models\NonWorkingDay;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AppointmentLifecycleService implements AppointmentLifecycleServiceInterface
{
    /**
     * Statuses eligible for automatic expiration once their consultation date has passed.
     *
     * @var list<string>
     */
    private const EXPIREABLE_PAST_STATUSES = [
        AppointmentBookingStatus::PendingConfirmation->value,
        'pending',
        AppointmentBookingStatus::Confirmed->value,
        'scheduled',
        AppointmentBookingStatus::WaitingAttention->value,
        'waiting',
        AppointmentBookingStatus::Preconsultation->value,
        AppointmentBookingStatus::ReadyForConsultation->value,
        AppointmentBookingStatus::InConsultation->value,
    ];

    public function __construct(
        protected SystemParameterServiceInterface $systemParameters,
        protected AppointmentNotificationServiceInterface $appointmentNotifications,
        protected AppointmentBookingAuditServiceInterface $bookingAudit,
    ) {}

    public function recordInitialCreation(AppointmentBooking $booking, User $actor): AppointmentBookingStatusHistory
    {
        $history = $this->bookingAudit->record(
            booking: $booking,
            eventType: 'created',
            actor: $actor,
            fromStatus: null,
            toStatus: (string) $booking->status,
            notes: $booking->parent_booking_id !== null
                ? "Cita sucesiva #{$booking->sequence_number} generada en seguimiento clínico."
                : 'Solicitud inicial de cita registrada.',
            newValues: array_filter([
                'status' => (string) $booking->status,
                'appointment_date' => $booking->appointment_date?->toDateString(),
                'appointment_time' => $booking->appointment_time,
                'queue_number' => $booking->queue_number,
                'doctor_name' => $booking->doctor_name,
                'outpatient_location' => $booking->outpatient_location,
            ], static fn ($value): bool => $value !== null && $value !== ''),
            metadata: [
                'patient_user_id' => $booking->patient_user_id,
                'booked_by_user_id' => $booking->booked_by_user_id ?? $actor->id,
                'auto_confirmed' => $booking->status === AppointmentBookingStatus::Confirmed->value,
            ],
            source: 'appointment_lifecycle',
        );

        if ($booking->status === AppointmentBookingStatus::Confirmed->value) {
            $this->appointmentNotifications->notifyEvent(
                $booking,
                AppointmentNotificationEvent::Approved,
                ['auto_confirmed' => true],
            );
        }

        return $history;
    }

    public function canPatientModifyBooking(AppointmentBooking $booking): array
    {
        $status = $booking->statusEnum();

        if (! $status->isPatientModifiable()) {
            return [
                'allowed' => false,
                'reason' => "La cita se encuentra en estado «{$status->label()}» y ya no puede cancelarse ni reprogramarse desde el portal.",
                'deadlineIso' => null,
            ];
        }

        if ($booking->appointment_date === null) {
            return [
                'allowed' => true,
                'reason' => null,
                'deadlineIso' => null,
            ];
        }

        // Cutoff: 24 hours strictly before 00:00 of the consultation day.
        $cutoff = CarbonImmutable::parse($booking->appointment_date->toDateString())
            ->startOfDay()
            ->subHours(24);

        if (CarbonImmutable::now()->greaterThanOrEqualTo($cutoff)) {
            return [
                'allowed' => false,
                'reason' => 'Solo puedes cancelar o reprogramar hasta 24 horas antes del día de la consulta.',
                'deadlineIso' => $cutoff->toIso8601String(),
            ];
        }

        return [
            'allowed' => true,
            'reason' => null,
            'deadlineIso' => $cutoff->toIso8601String(),
        ];
    }

    public function isBeneficiaryPenalized(User $beneficiary): array
    {
        if (! $this->systemParameters->isNoShowPenaltyEnabled()) {
            return [
                'isPenalized' => false,
                'penaltyUntil' => null,
                'penaltyUntilFormatted' => null,
            ];
        }

        if ($beneficiary->booking_penalty_until !== null && $beneficiary->booking_penalty_until->isFuture()) {
            return [
                'isPenalized' => true,
                'penaltyUntil' => $beneficiary->booking_penalty_until->toIso8601String(),
                'penaltyUntilFormatted' => $beneficiary->booking_penalty_until->translatedFormat('d M Y'),
            ];
        }

        return [
            'isPenalized' => false,
            'penaltyUntil' => null,
            'penaltyUntilFormatted' => null,
        ];
    }

    public function applyNoShowPenaltyIfNeeded(User $beneficiary): ?Carbon
    {
        if (! $this->systemParameters->isNoShowPenaltyEnabled()) {
            return null;
        }

        $recentStatuses = AppointmentBooking::query()
            ->where('patient_user_id', $beneficiary->id)
            ->whereIn('status', [
                AppointmentBookingStatus::NoShow->value,
                AppointmentBookingStatus::Completed->value,
            ])
            ->orderByDesc('appointment_date')
            ->orderByDesc('id')
            ->limit(3)
            ->pluck('status')
            ->all();

        if (count($recentStatuses) < 3) {
            return null;
        }

        foreach ($recentStatuses as $rawStatus) {
            if ($rawStatus !== AppointmentBookingStatus::NoShow->value) {
                return null;
            }
        }

        $penaltyUntil = Carbon::now()->addMonth();
        $beneficiary->update([
            'booking_penalty_until' => $penaltyUntil,
        ]);

        return $penaltyUntil;
    }

    public function transitionStatus(
        AppointmentBooking $booking,
        AppointmentBookingStatus $targetStatus,
        User $actor,
        ?string $notes = null,
        bool $bypassSequenceCheck = false,
    ): AppointmentBooking {
        return DB::transaction(function () use ($booking, $targetStatus, $actor, $notes, $bypassSequenceCheck): AppointmentBooking {
            /** @var AppointmentBooking $locked */
            $locked = AppointmentBooking::query()
                ->lockForUpdate()
                ->findOrFail($booking->id);

            $currentStatus = $locked->statusEnum();
            $modality = $locked->appointment_modality instanceof AppointmentModality
                ? $locked->appointment_modality
                : AppointmentModality::InPerson;

            if (! $bypassSequenceCheck && ! in_array($targetStatus, $currentStatus->allowedNextForModality($modality), true)) {
                throw ValidationException::withMessages([
                    'status' => "No es válido pasar de «{$currentStatus->label()}» a «{$targetStatus->label()}» para esta modalidad.",
                ]);
            }

            $updates = [
                'status' => $targetStatus->value,
            ];

            $oldValues = ['status' => $currentStatus->value];
            $newValues = ['status' => $targetStatus->value];

            if ($targetStatus === AppointmentBookingStatus::Confirmed && $locked->confirmed_at === null) {
                $updates['confirmed_at'] = now();
                $updates['confirmed_by_user_id'] = $actor->id;
                $oldValues['confirmed_at'] = null;
                $newValues['confirmed_at'] = $updates['confirmed_at']->toIso8601String();
            }

            $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update($updates));

            $eventType = match ($targetStatus) {
                AppointmentBookingStatus::Confirmed => 'confirmed',
                AppointmentBookingStatus::Preconsultation => 'preconsultation_sent',
                default => 'transition',
            };

            $this->bookingAudit->record(
                booking: $locked,
                eventType: $eventType,
                actor: $actor,
                fromStatus: $currentStatus->value,
                toStatus: $targetStatus->value,
                notes: $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                oldValues: $oldValues,
                newValues: $newValues,
            );

            if ($targetStatus === AppointmentBookingStatus::NoShow) {
                $beneficiary = $locked->patient;

                if ($beneficiary !== null) {
                    $this->applyNoShowPenaltyIfNeeded($beneficiary);
                }
            }

            $refreshed = $locked->refresh();

            if ($currentStatus !== AppointmentBookingStatus::Confirmed && $targetStatus === AppointmentBookingStatus::Confirmed) {
                $this->appointmentNotifications->notifyEvent($refreshed, AppointmentNotificationEvent::Approved);
            } elseif ($currentStatus !== AppointmentBookingStatus::Completed && $targetStatus === AppointmentBookingStatus::Completed) {
                $this->appointmentNotifications->notifyEvent(
                    $refreshed,
                    AppointmentNotificationEvent::Completed,
                    ['notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null],
                );
            } elseif ($currentStatus !== AppointmentBookingStatus::Cancelled && $targetStatus === AppointmentBookingStatus::Cancelled) {
                $this->appointmentNotifications->notifyEvent(
                    $refreshed,
                    AppointmentNotificationEvent::Cancelled,
                    ['reason' => $notes !== null && trim($notes) !== '' ? trim($notes) : null],
                );
            }

            return $refreshed;
        });
    }

    public function cancelBooking(
        AppointmentBooking $booking,
        User $actor,
        string $reason,
        bool $enforce24HourWindow = true,
    ): AppointmentBooking {
        return DB::transaction(function () use ($booking, $actor, $reason, $enforce24HourWindow): AppointmentBooking {
            /** @var AppointmentBooking $locked */
            $locked = AppointmentBooking::query()
                ->with('appointmentSlot.schedule', 'doctor')
                ->lockForUpdate()
                ->findOrFail($booking->id);

            $currentStatus = $locked->statusEnum();

            if ($currentStatus->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => "La cita ya se encuentra en estado terminal («{$currentStatus->label()}»).",
                ]);
            }

            if ($enforce24HourWindow) {
                $modCheck = $this->canPatientModifyBooking($locked);

                if (! $modCheck['allowed']) {
                    throw ValidationException::withMessages([
                        'appointment_date' => $modCheck['reason'] ?? 'No puedes cancelar esta cita dentro de las 24 horas previas.',
                    ]);
                }
            }

            $cleanReason = trim($reason);

            if ($cleanReason === '') {
                $cleanReason = 'Cancelada desde el portal.';
            }

            $previousArrivalOrder = $locked->arrival_order;
            $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                'status' => AppointmentBookingStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $actor->id,
                'cancellation_reason' => $cleanReason,
            ]));

            $slotReopened = $this->releaseSlotSafely($locked);

            $this->bookingAudit->record(
                booking: $locked,
                eventType: 'cancelled',
                actor: $actor,
                fromStatus: $currentStatus->value,
                toStatus: AppointmentBookingStatus::Cancelled->value,
                notes: $cleanReason,
                oldValues: [
                    'status' => $currentStatus->value,
                    'cancellation_reason' => $locked->getOriginal('cancellation_reason'),
                ],
                newValues: [
                    'status' => AppointmentBookingStatus::Cancelled->value,
                    'cancellation_reason' => $cleanReason,
                ],
                metadata: [
                    'enforced_24h_window' => $enforce24HourWindow,
                    'slot_reopened' => $slotReopened,
                    'previous_arrival_order' => $previousArrivalOrder,
                ],
            );

            $refreshed = $locked->refresh();

            $this->appointmentNotifications->notifyEvent(
                $refreshed,
                AppointmentNotificationEvent::Cancelled,
                ['reason' => $cleanReason],
            );

            return $refreshed;
        });
    }

    public function getRescheduleOptions(AppointmentBooking $booking, ?string $month = null): array
    {
        $normalizedMonth = ($month !== null && preg_match('/^\d{4}-\d{2}$/', $month) === 1)
            ? $month
            : null;
        $todayStr = CarbonImmutable::today()->toDateString();

        if ($booking->doctor_id === null) {
            return [
                'today' => $todayStr,
                'availability' => [
                    'month' => $normalizedMonth ?? CarbonImmutable::today()->format('Y-m'),
                    'first_available_date' => null,
                    'available_months' => [],
                    'days' => [],
                    'day_summaries' => [],
                ],
                'days' => [],
            ];
        }

        $registrationService = app(AppointmentBookingRegistrationServiceInterface::class);
        $modalityValue = ($booking->appointment_modality ?? AppointmentModality::InPerson)->value;
        $tomorrowStr = CarbonImmutable::tomorrow()->toDateString();
        $currentBookingDate = $booking->appointment_date?->toDateString();

        $filterAvailability = function (array $rawAvailability) use ($tomorrowStr, $currentBookingDate): array {
            $filteredDays = [];
            $filteredSummaries = [];
            $rawDays = $rawAvailability['days'] ?? [];
            $rawSummaries = $rawAvailability['day_summaries'] ?? [];

            foreach ($rawDays as $dateIso => $slots) {
                if (! is_array($slots) || $slots === []) {
                    continue;
                }

                // Enforce at least tomorrow so rescheduled date respects future booking window and differs from current booking date
                if ($dateIso < $tomorrowStr || $dateIso === $currentBookingDate) {
                    continue;
                }

                $filteredDays[$dateIso] = $slots;

                if (isset($rawSummaries[$dateIso]) && is_array($rawSummaries[$dateIso])) {
                    $filteredSummaries[$dateIso] = $rawSummaries[$dateIso];
                }
            }

            ksort($filteredDays);
            ksort($filteredSummaries);

            return [
                'days' => $filteredDays,
                'day_summaries' => $filteredSummaries,
            ];
        };

        $rawAvailability = $registrationService->getDoctorAvailability(
            doctorId: (int) $booking->doctor_id,
            specialtyId: $booking->medical_specialty_id !== null ? (int) $booking->medical_specialty_id : null,
            month: $normalizedMonth,
            modality: $modalityValue,
        );

        $activeMonth = (string) ($rawAvailability['month'] ?? ($normalizedMonth ?? CarbonImmutable::today()->format('Y-m')));
        $filtered = $filterAvailability($rawAvailability);

        if ($normalizedMonth === null && $filtered['days'] === []) {
            $availableMonths = array_values(array_filter(
                $rawAvailability['available_months'] ?? [],
                static fn (mixed $candidate): bool => is_string($candidate) && $candidate > $activeMonth,
            ));
            sort($availableMonths);

            $nextMonthKey = CarbonImmutable::today()->addMonth()->format('Y-m');
            if ($nextMonthKey > $activeMonth && ! in_array($nextMonthKey, $availableMonths, true)) {
                $availableMonths[] = $nextMonthKey;
                sort($availableMonths);
            }

            foreach ($availableMonths as $candidateMonth) {
                $candidateAvailability = $registrationService->getDoctorAvailability(
                    doctorId: (int) $booking->doctor_id,
                    specialtyId: $booking->medical_specialty_id !== null ? (int) $booking->medical_specialty_id : null,
                    month: $candidateMonth,
                    modality: $modalityValue,
                );
                $candidateFiltered = $filterAvailability($candidateAvailability);

                if ($candidateFiltered['days'] !== []) {
                    $rawAvailability = $candidateAvailability;
                    $activeMonth = (string) ($candidateAvailability['month'] ?? $candidateMonth);
                    $filtered = $candidateFiltered;
                    break;
                }
            }
        }

        $filteredDays = $filtered['days'];
        $filteredSummaries = $filtered['day_summaries'];
        $rawFirstAvailableDate = is_string($rawAvailability['first_available_date'] ?? null)
            ? $rawAvailability['first_available_date']
            : null;

        if (
            $filteredDays !== [] &&
            (
                $rawFirstAvailableDate === null ||
                $rawFirstAvailableDate < $tomorrowStr ||
                $rawFirstAvailableDate === $currentBookingDate
            )
        ) {
            $firstAvailableDate = (string) array_key_first($filteredDays);
        } elseif ($rawFirstAvailableDate !== null && $rawFirstAvailableDate >= $tomorrowStr && $rawFirstAvailableDate !== $currentBookingDate) {
            $firstAvailableDate = $rawFirstAvailableDate;
        } else {
            $firstAvailableDate = $filteredDays !== [] ? (string) array_key_first($filteredDays) : null;
        }

        $daysMap = [];

        foreach ($filteredDays as $dateIso => $slots) {
            /** @var CarbonImmutable $parsed */
            $parsed = CarbonImmutable::parse($dateIso)->locale('es');
            $summary = $filteredSummaries[$dateIso] ?? null;
            $firstSlot = $slots[0];

            $daysMap[$dateIso] = [
                'dateIso' => $dateIso,
                'dayShort' => ucfirst(mb_substr($parsed->isoFormat('ddd'), 0, 3)),
                'dayNumber' => (int) $parsed->day,
                'monthShort' => ucfirst(str_replace('.', '', $parsed->isoFormat('MMM'))),
                'fullLabel' => ucfirst($parsed->isoFormat('dddd D [de] MMMM')),
                'availableTurns' => (int) ($summary['available_spots'] ?? count($slots)),
                'nextQueueNumber' => $firstSlot['queue_number'] ?? null,
                'shiftLabel' => (string) ($firstSlot['shift_label'] ?? ''),
                'defaultSlotId' => isset($firstSlot['slot_id']) ? (int) $firstSlot['slot_id'] : null,
                'slots' => $slots,
            ];
        }

        ksort($daysMap);

        return [
            'today' => $todayStr,
            'availability' => [
                'month' => $activeMonth,
                'first_available_date' => $firstAvailableDate,
                'available_months' => array_values($rawAvailability['available_months'] ?? []),
                'days' => $filteredDays,
                'day_summaries' => $filteredSummaries,
            ],
            'days' => array_values($daysMap),
        ];
    }

    public function rescheduleBooking(
        AppointmentBooking $booking,
        User $actor,
        string $targetDate,
        ?int $targetSlotId = null,
        bool $enforce24HourWindow = true,
    ): AppointmentBooking {
        return DB::transaction(function () use ($booking, $actor, $targetDate, $targetSlotId, $enforce24HourWindow): AppointmentBooking {
            /** @var AppointmentBooking $locked */
            $locked = AppointmentBooking::query()
                ->with('appointmentSlot.schedule', 'doctor')
                ->lockForUpdate()
                ->findOrFail($booking->id);

            $currentStatus = $locked->statusEnum();

            if ($currentStatus->isTerminal()) {
                throw ValidationException::withMessages([
                    'status' => "No puedes reprogramar una cita en estado «{$currentStatus->label()}».",
                ]);
            }

            if ($enforce24HourWindow) {
                $modCheck = $this->canPatientModifyBooking($locked);

                if (! $modCheck['allowed']) {
                    throw ValidationException::withMessages([
                        'appointment_date' => $modCheck['reason'] ?? 'Solo puedes reprogramar con al menos 24 horas de anticipación.',
                    ]);
                }
            }

            $parsedTargetDate = CarbonImmutable::parse($targetDate);
            $targetDateStr = $parsedTargetDate->toDateString();

            if ($targetDateStr <= CarbonImmutable::today()->toDateString()) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'Selecciona una fecha futura disponible para reprogramar la cita.',
                ]);
            }

            if ($locked->doctor_id === null || $locked->medical_specialty_id === null) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'La cita no tiene agenda médica asociada para reprogramación.',
                ]);
            }

            $isBlockedDay = NonWorkingDay::query()
                ->where(function ($q) use ($locked): void {
                    $q->where(function ($global): void {
                        $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                    })
                        ->orWhere('doctor_id', $locked->doctor_id)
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

            $modality = ($locked->appointment_modality ?? AppointmentModality::InPerson)->value;

            $candidateSlots = AppointmentSlot::query()
                ->where('doctor_id', $locked->doctor_id)
                ->where('medical_specialty_id', $locked->medical_specialty_id)
                ->whereDate('slot_date', $targetDateStr)
                ->where('slot_type', SlotType::Attention->value)
                ->where('visibility', SlotVisibility::Public->value)
                ->where('appointment_modality', $modality)
                ->whereIn('status', [SlotStatus::Available->value, SlotStatus::Booked->value])
                ->where('capacity', '>', 0)
                ->whereHas('schedule', fn ($q) => $q->where('is_active', true))
                ->orderBy('queue_number')
                ->orderBy('start_time')
                ->lockForUpdate()
                ->get();

            $dayBookings = AppointmentBooking::query()
                ->where('doctor_id', $locked->doctor_id)
                ->where('id', '!=', $locked->id)
                ->whereDate('appointment_date', $targetDateStr)
                ->whereNotIn('status', [
                    AppointmentBookingStatus::Cancelled->value,
                    AppointmentBookingStatus::Expired->value,
                ])
                ->get(['appointment_slot_id']);

            $slotBookingCounts = [];
            foreach ($dayBookings as $otherBooking) {
                if ($otherBooking->appointment_slot_id !== null) {
                    $slotBookingCounts[$otherBooking->appointment_slot_id] = ($slotBookingCounts[$otherBooking->appointment_slot_id] ?? 0) + 1;
                }
            }

            /** @var AppointmentSlot|null $newSlot */
            $newSlot = $candidateSlots->first(function (AppointmentSlot $candidate) use ($targetSlotId, $slotBookingCounts): bool {
                if ($candidate->status !== SlotStatus::Available) {
                    return false;
                }

                if ($targetSlotId !== null && $candidate->id !== $targetSlotId) {
                    return false;
                }

                $occupied = $slotBookingCounts[$candidate->id] ?? 0;

                return $occupied < (int) $candidate->capacity;
            });

            if ($newSlot === null) {
                throw ValidationException::withMessages([
                    'appointment_date' => 'No hay turnos disponibles en esa fecha para el médico y modalidad de la cita.',
                ]);
            }

            $oldDateStr = $locked->appointment_date?->toDateString();
            $oldTimeStr = (string) $locked->appointment_time;

            // Release the previous slot before occupying the new one.
            $this->releaseSlotSafely($locked);

            $newSlotTime = substr((string) $newSlot->start_time, 0, 5);
            $nextQueue = $newSlot->queue_number ?? ($dayBookings->count() + 1);
            $newOccupiedCount = ($slotBookingCounts[$newSlot->id] ?? 0) + 1;

            if ($newOccupiedCount >= (int) $newSlot->capacity) {
                $newSlot->update([
                    'status' => SlotStatus::Booked,
                    'patient_name' => $locked->patient?->name,
                ]);
            }

            $oldQueueNumber = $locked->queue_number;
            $oldArrivalOrder = $locked->arrival_order;
            $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                'appointment_date' => $targetDateStr,
                'appointment_time' => $newSlotTime,
                'appointment_slot_id' => $newSlot->id,
                'queue_number' => $nextQueue,
                'arrival_order' => null,
                'rescheduled_at' => now(),
                'rescheduled_by_user_id' => $actor->id,
                'reminder_48h_sent_at' => null,
                'reminder_24h_sent_at' => null,
            ]));

            $this->bookingAudit->record(
                booking: $locked,
                eventType: 'rescheduled',
                actor: $actor,
                fromStatus: $currentStatus->value,
                toStatus: $locked->status,
                notes: "Reprogramada del {$oldDateStr} ({$oldTimeStr}) al {$targetDateStr} (Turno #{$nextQueue}).",
                oldValues: [
                    'appointment_date' => $oldDateStr,
                    'appointment_time' => $oldTimeStr,
                    'queue_number' => $oldQueueNumber,
                    'arrival_order' => $oldArrivalOrder,
                ],
                newValues: [
                    'appointment_date' => $targetDateStr,
                    'appointment_time' => $newSlotTime,
                    'queue_number' => $nextQueue,
                    'arrival_order' => null,
                ],
                metadata: [
                    'previous_date' => $oldDateStr,
                    'previous_time' => $oldTimeStr,
                    'new_date' => $targetDateStr,
                    'new_slot_id' => $newSlot->id,
                    'new_queue_number' => $nextQueue,
                ],
            );

            $refreshed = $locked->refresh();

            $this->appointmentNotifications->notifyEvent(
                $refreshed,
                AppointmentNotificationEvent::Rescheduled,
                [
                    'previous_date' => $oldDateStr,
                    'previous_time' => $oldTimeStr,
                    'new_date' => $targetDateStr,
                    'new_time' => $newSlotTime,
                    'new_queue_number' => $nextQueue,
                ],
            );

            return $refreshed;
        });
    }

    public function expireUnconfirmedBookings(): int
    {
        return $this->expireUnprogressedPastBookings(null, 'system_scheduler');
    }

    /**
     * @param  list<int>|null  $patientUserIds
     */
    public function expireUnprogressedPastBookings(?array $patientUserIds = null, string $source = 'system_scheduler'): int
    {
        if ($patientUserIds !== null && $patientUserIds === []) {
            return 0;
        }

        $clinicTimezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $todayStr = CarbonImmutable::now($clinicTimezone)->toDateString();
        $expiredCount = 0;

        $candidatesQuery = AppointmentBooking::query()
            ->with('appointmentSlot.schedule', 'doctor')
            ->whereIn('status', self::EXPIREABLE_PAST_STATUSES)
            ->whereDate('appointment_date', '<', $todayStr);

        if ($patientUserIds !== null) {
            $candidatesQuery->whereIn('patient_user_id', $patientUserIds);
        }

        $candidates = $candidatesQuery->get();

        foreach ($candidates as $booking) {
            DB::transaction(function () use ($booking, $todayStr, $source, &$expiredCount): void {
                /** @var AppointmentBooking|null $locked */
                $locked = AppointmentBooking::query()
                    ->with('appointmentSlot.schedule', 'doctor')
                    ->lockForUpdate()
                    ->find($booking->id);

                if (
                    $locked === null
                    || $locked->appointment_date === null
                    || $locked->appointment_date->toDateString() >= $todayStr
                    || ! in_array(strtolower(trim((string) $locked->status)), self::EXPIREABLE_PAST_STATUSES, true)
                ) {
                    return;
                }

                $previousStatus = $locked->statusEnum();
                $notes = match ($previousStatus) {
                    AppointmentBookingStatus::PendingConfirmation => 'Cita expirada automáticamente por falta de confirmación previa a la fecha pautada.',
                    AppointmentBookingStatus::Confirmed => 'Cita expirada automáticamente al vencer la fecha pautada sin avanzar en el flujo de atención.',
                    default => "Cita expirada automáticamente al vencer la fecha pautada sin finalizar (último estado: {$previousStatus->label()}).",
                };

                $this->bookingAudit->withoutObserverAudit($locked->id, fn () => $locked->update([
                    'status' => AppointmentBookingStatus::Expired->value,
                    'expired_at' => now(),
                ]));

                $this->releaseSlotSafely($locked);

                $this->bookingAudit->record(
                    booking: $locked,
                    eventType: 'expired',
                    actor: null,
                    fromStatus: $previousStatus->value,
                    toStatus: AppointmentBookingStatus::Expired->value,
                    notes: $notes,
                    oldValues: ['status' => $previousStatus->value],
                    newValues: ['status' => AppointmentBookingStatus::Expired->value],
                    source: $source,
                );

                $expiredCount += 1;
            });
        }

        return $expiredCount;
    }

    private function releaseSlotSafely(AppointmentBooking $booking): bool
    {
        $slot = $booking->appointmentSlot;

        if ($slot === null) {
            return false;
        }

        $otherActiveOnSlot = AppointmentBooking::query()
            ->where('appointment_slot_id', $slot->id)
            ->where('id', '!=', $booking->id)
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
            ])
            ->count();

        if ($otherActiveOnSlot >= (int) $slot->capacity) {
            return false;
        }

        if ($booking->appointment_date === null) {
            return false;
        }

        // If the appointment is on a future date, always reopen the slot cleanly.
        if ($booking->appointment_date->isFuture()) {
            $slot->update([
                'status' => SlotStatus::Available,
                'patient_name' => null,
            ]);

            return true;
        }

        // Same-day cancellation rule: ONLY reopen the slot if today's schedule/doctor are active and this turn has not elapsed.
        if ($booking->appointment_date->isToday()) {
            if (! $this->canSameDaySlotBeReopened($booking, $slot)) {
                return false;
            }

            $slot->update([
                'status' => SlotStatus::Available,
                'patient_name' => null,
            ]);

            return true;
        }

        return false;
    }

    private function canSameDaySlotBeReopened(AppointmentBooking $booking, AppointmentSlot $slot): bool
    {
        $doctor = $booking->doctor;

        if ($doctor === null || ! $doctor->is_active) {
            return false;
        }

        $schedule = $slot->schedule;

        if ($schedule === null || ! $schedule->is_active) {
            return false;
        }

        $today = CarbonImmutable::today();
        $todayStr = $today->toDateString();

        $isNonWorkingDay = NonWorkingDay::query()
            ->where(function ($q) use ($doctor, $booking): void {
                $q->where(function ($global): void {
                    $global->whereNull('doctor_id')->whereNull('medical_specialty_id');
                })
                    ->orWhere('doctor_id', $doctor->id)
                    ->orWhere(function ($spec) use ($booking): void {
                        $spec->whereNull('doctor_id')->where('medical_specialty_id', $booking->medical_specialty_id);
                    });
            })
            ->get(['date', 'is_recurring'])
            ->contains(fn (NonWorkingDay $nwd): bool => $nwd->date !== null && (
                $nwd->date->toDateString() === $todayStr
                || ($nwd->is_recurring && $nwd->date->format('m-d') === $today->format('m-d'))
            ));

        if ($isNonWorkingDay) {
            return false;
        }

        $endTime = substr((string) ($slot->end_time ?: $schedule->end_time ?: '23:59'), 0, 5);
        $nowTime = CarbonImmutable::now()->format('H:i');

        return $endTime > $nowTime;
    }

    private function resolveActorRoleSlug(User $actor): ?string
    {
        $actor->loadMissing('activeRole');

        $activeRole = $actor->activeRole ?? $actor->primaryRole();

        return $activeRole !== null ? $activeRole->slug : null;
    }
}
