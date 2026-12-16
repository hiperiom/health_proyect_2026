<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceEventType;
use App\Enums\AttendanceShiftState;
use App\Exceptions\AttendanceDomainException;
use App\Models\StaffAttendanceLog;
use App\Models\User;

final readonly class AttendanceStateMachine
{
    public function currentStateForUser(User $user): AttendanceShiftState
    {
        $latest = StaffAttendanceLog::query()
            ->where('user_id', $user->id)
            ->whereIn('event_type', AttendanceEventType::operationalValues())
            ->orderByDesc('id')
            ->first(['id', 'new_state']);

        if ($latest === null) {
            return AttendanceShiftState::FueraDeTurno;
        }

        return $latest->new_state;
    }

    /**
     * @return list<AttendanceEventType>
     */
    public function allowedEvents(AttendanceShiftState $state): array
    {
        return match ($state) {
            AttendanceShiftState::FueraDeTurno, AttendanceShiftState::Finalizada => [
                AttendanceEventType::ClockIn,
            ],
            AttendanceShiftState::EnJornada => [
                AttendanceEventType::PauseStart,
                AttendanceEventType::ClockOut,
            ],
            AttendanceShiftState::EnPausa => [
                AttendanceEventType::PauseEnd,
                AttendanceEventType::ClockOut,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public function allowedEventValues(AttendanceShiftState $state): array
    {
        return array_map(
            static fn (AttendanceEventType $event): string => $event->value,
            $this->allowedEvents($state)
        );
    }

    public function transition(AttendanceShiftState $current, AttendanceEventType $event): AttendanceShiftState
    {
        $allowed = $this->allowedEvents($current);

        if (! in_array($event, $allowed, true)) {
            $allowedLabels = implode(', ', array_map(
                static fn (AttendanceEventType $allowedEvent): string => $allowedEvent->label(),
                $allowed
            ));

            throw new AttendanceDomainException(
                "Transición inválida: desde el estado [{$current->label()}] no se permite [{$event->label()}]. Acciones permitidas: {$allowedLabels}.",
                409,
                'INVALID_STATE_TRANSITION',
                [
                    'current_state' => $current->value,
                    'attempted_event' => $event->value,
                    'allowed_events' => $this->allowedEventValues($current),
                ]
            );
        }

        return match ($event) {
            AttendanceEventType::ClockIn, AttendanceEventType::PauseEnd => AttendanceShiftState::EnJornada,
            AttendanceEventType::PauseStart => AttendanceShiftState::EnPausa,
            AttendanceEventType::ClockOut => AttendanceShiftState::Finalizada,
            AttendanceEventType::CorrectionNote => $current,
        };
    }
}
