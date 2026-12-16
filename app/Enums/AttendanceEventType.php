<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceEventType: string
{
    case ClockIn = 'clock_in';
    case PauseStart = 'pause_start';
    case PauseEnd = 'pause_end';
    case ClockOut = 'clock_out';
    case CorrectionNote = 'correction_note';

    public function label(): string
    {
        return match ($this) {
            self::ClockIn => 'Entrada de jornada',
            self::PauseStart => 'Inicio de pausa',
            self::PauseEnd => 'Fin de pausa',
            self::ClockOut => 'Salida de jornada',
            self::CorrectionNote => 'Nota de corrección auditada',
        };
    }

    public function isOperational(): bool
    {
        return $this !== self::CorrectionNote;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * @return list<string>
     */
    public static function operationalValues(): array
    {
        return [
            self::ClockIn->value,
            self::PauseStart->value,
            self::PauseEnd->value,
            self::ClockOut->value,
        ];
    }
}
