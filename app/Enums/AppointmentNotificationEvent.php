<?php

declare(strict_types=1);

namespace App\Enums;

enum AppointmentNotificationEvent: string
{
    case Approved = 'approved';
    case Cancelled = 'cancelled';
    case Rescheduled = 'rescheduled';
    case Completed = 'completed';
    case Reminder48h = 'reminder_48h';
    case Reminder24h = 'reminder_24h';

    public function label(): string
    {
        return match ($this) {
            self::Approved => 'Cita aprobada',
            self::Cancelled => 'Cita cancelada',
            self::Rescheduled => 'Cita reprogramada',
            self::Completed => 'Cita finalizada',
            self::Reminder48h => 'Recordatorio 48 horas antes',
            self::Reminder24h => 'Recordatorio 24 horas antes',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Approved => 'calendar-check',
            self::Cancelled => 'calendar-x',
            self::Rescheduled => 'calendar-clock',
            self::Completed => 'check-circle',
            self::Reminder48h, self::Reminder24h => 'clock',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Approved, self::Completed => 'success',
            self::Cancelled => 'danger',
            self::Rescheduled => 'warning',
            self::Reminder48h => 'info',
            self::Reminder24h => 'primary',
        };
    }
}
