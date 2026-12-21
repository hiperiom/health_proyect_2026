<?php

declare(strict_types=1);

namespace App\Services\Appointments;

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
    public function __construct(
        protected SystemParameterServiceInterface $systemParameters,
        protected AppointmentNotificationServiceInterface $appointmentNotifications,
    ) {}

    public function recordInitialCreation(AppointmentBooking $booking, User $actor): AppointmentBookingStatusHistory
    {
        $actorRole = $this->resolveActorRoleSlug($actor);

        $history = AppointmentBookingStatusHistory::query()->create([
            'appointment_booking_id' => $booking->id,
            'from_status' => null,
            'to_status' => (string) $booking->status,
            'event_type' => 'created',
            'changed_by_user_id' => $actor->id,
            'changed_by_role' => $actorRole,
            'notes' => $booking->parent_booking_id !== null
                ? "Cita sucesiva #{$booking->sequence_number} generada en seguimiento clínico."
                : 'Solicitud inicial de cita registrada.',
            'metadata' => [
                'patient_user_id' => $booking->patient_user_id,
                'booked_by_user_id' => $booking->booked_by_user_id ?? $actor->id,
                'auto_confirmed' => $booking->status === AppointmentBookingStatus::Confirmed->value,
            ],
            'created_at' => now(),
        ]);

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

            if ($targetStatus === AppointmentBookingStatus::Confirmed && $locked->confirmed_at === null) {
                $updates['confirmed_at'] = now();
                $updates['confirmed_by_user_id'] = $actor->id;
            }

            $locked->update($updates);

            AppointmentBookingStatusHistory::query()->create([
                'appointment_booking_id' => $locked->id,
                'from_status' => $currentStatus->value,
                'to_status' => $targetStatus->value,
                'event_type' => 'transition',
                'changed_by_user_id' => $actor->id,
                'changed_by_role' => $this->resolveActorRoleSlug($actor),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'created_at' => now(),
            ]);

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

            $locked->update([
                'status' => AppointmentBookingStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancelled_by_user_id' => $actor->id,
                'cancellation_reason' => $cleanReason,
            ]);

            $slotReopened = $this->releaseSlotSafely($locked);

            AppointmentBookingStatusHistory::query()->create([
                'appointment_booking_id' => $locked->id,
                'from_status' => $currentStatus->value,
                'to_status' => AppointmentBookingStatus::Cancelled->value,
                'event_type' => 'cancelled',
                'changed_by_user_id' => $actor->id,
                'changed_by_role' => $this->resolveActorRoleSlug($actor),
                'notes' => $cleanReason,
                'metadata' => [
                    'enforced_24h_window' => $enforce24HourWindow,
                    'slot_reopened' => $slotReopened,
                ],
                'created_at' => now(),
            ]);

            $refreshed = $locked->refresh();

            $this->appointmentNotifications->notifyEvent(
                $refreshed,
                AppointmentNotificationEvent::Cancelled,
                ['reason' => $cleanReason],
            );

            return $refreshed;
        });
    }

    public function getRescheduleOptions(AppointmentBooking $booking): array
    {
        if ($booking->doctor_id === null) {
            return ['days' => []];
        }

        $registrationService = app(AppointmentBookingRegistrationServiceInterface::class);
        $modalityValue = ($booking->appointment_modality ?? AppointmentModality::InPerson)->value;

        $currentMonth = CarbonImmutable::today()->format('Y-m');
        $nextMonth = CarbonImmutable::today()->addMonth()->format('Y-m');

        $monthsData = [
            $registrationService->getDoctorAvailability(
                doctorId: (int) $booking->doctor_id,
                specialtyId: $booking->medical_specialty_id !== null ? (int) $booking->medical_specialty_id : null,
                month: $currentMonth,
                modality: $modalityValue,
            ),
            $registrationService->getDoctorAvailability(
                doctorId: (int) $booking->doctor_id,
                specialtyId: $booking->medical_specialty_id !== null ? (int) $booking->medical_specialty_id : null,
                month: $nextMonth,
                modality: $modalityValue,
            ),
        ];

        $currentBookingDate = $booking->appointment_date?->toDateString();
        $tomorrowStr = CarbonImmutable::tomorrow()->toDateString();
        $daysMap = [];

        foreach ($monthsData as $availability) {
            $days = $availability['days'];
            $summaries = $availability['day_summaries'];

            foreach ($days as $dateIso => $slots) {
                if ($slots === []) {
                    continue;
                }

                // Enforce at least tomorrow so rescheduled date respects future booking window and differs when appropriate
                if ($dateIso < $tomorrowStr || $dateIso === $currentBookingDate) {
                    continue;
                }

                if (isset($daysMap[$dateIso])) {
                    continue;
                }

                /** @var CarbonImmutable $parsed */
                $parsed = CarbonImmutable::parse($dateIso)->locale('es');
                $summary = $summaries[$dateIso] ?? null;
                $firstSlot = $slots[0];

                $daysMap[$dateIso] = [
                    'dateIso' => $dateIso,
                    'dayShort' => ucfirst(mb_substr($parsed->isoFormat('ddd'), 0, 3)),
                    'dayNumber' => (int) $parsed->day,
                    'monthShort' => ucfirst(str_replace('.', '', $parsed->isoFormat('MMM'))),
                    'fullLabel' => ucfirst($parsed->isoFormat('dddd D [de] MMMM')),
                    'availableTurns' => (int) ($summary['available_spots'] ?? count($slots)),
                    'nextQueueNumber' => $firstSlot['queue_number'],
                    'shiftLabel' => $firstSlot['shift_label'],
                    'defaultSlotId' => (int) $firstSlot['slot_id'],
                    'slots' => $slots,
                ];
            }
        }

        ksort($daysMap);

        return [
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

            $locked->update([
                'appointment_date' => $targetDateStr,
                'appointment_time' => $newSlotTime,
                'appointment_slot_id' => $newSlot->id,
                'queue_number' => $nextQueue,
                'reminder_48h_sent_at' => null,
                'reminder_24h_sent_at' => null,
            ]);

            AppointmentBookingStatusHistory::query()->create([
                'appointment_booking_id' => $locked->id,
                'from_status' => $currentStatus->value,
                'to_status' => $locked->status,
                'event_type' => 'rescheduled',
                'changed_by_user_id' => $actor->id,
                'changed_by_role' => $this->resolveActorRoleSlug($actor),
                'notes' => "Reprogramada del {$oldDateStr} ({$oldTimeStr}) al {$targetDateStr} (Turno #{$nextQueue}).",
                'metadata' => [
                    'previous_date' => $oldDateStr,
                    'previous_time' => $oldTimeStr,
                    'new_date' => $targetDateStr,
                    'new_slot_id' => $newSlot->id,
                    'new_queue_number' => $nextQueue,
                ],
                'created_at' => now(),
            ]);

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
        $todayStr = CarbonImmutable::today()->toDateString();
        $expiredCount = 0;

        $candidates = AppointmentBooking::query()
            ->with('appointmentSlot.schedule', 'doctor')
            ->where('status', AppointmentBookingStatus::PendingConfirmation->value)
            ->whereDate('appointment_date', '<', $todayStr)
            ->get();

        foreach ($candidates as $booking) {
            DB::transaction(function () use ($booking, &$expiredCount): void {
                /** @var AppointmentBooking|null $locked */
                $locked = AppointmentBooking::query()
                    ->with('appointmentSlot.schedule', 'doctor')
                    ->lockForUpdate()
                    ->find($booking->id);

                if ($locked === null || $locked->status !== AppointmentBookingStatus::PendingConfirmation->value) {
                    return;
                }

                $locked->update([
                    'status' => AppointmentBookingStatus::Expired->value,
                    'expired_at' => now(),
                ]);

                $this->releaseSlotSafely($locked);

                AppointmentBookingStatusHistory::query()->create([
                    'appointment_booking_id' => $locked->id,
                    'from_status' => AppointmentBookingStatus::PendingConfirmation->value,
                    'to_status' => AppointmentBookingStatus::Expired->value,
                    'event_type' => 'expired',
                    'changed_by_user_id' => null,
                    'changed_by_role' => 'system',
                    'notes' => 'Cita expirada automáticamente por falta de confirmación previa a la fecha pautada.',
                    'created_at' => now(),
                ]);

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
