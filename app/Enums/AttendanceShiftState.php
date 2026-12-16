<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceShiftState: string
{
    case FueraDeTurno = 'FUERA_DE_TURNO';
    case EnJornada = 'EN_JORNADA';
    case EnPausa = 'EN_PAUSA';
    case Finalizada = 'FINALIZADA';

    public function label(): string
    {
        return match ($this) {
            self::FueraDeTurno => 'Fuera de turno',
            self::EnJornada => 'En jornada',
            self::EnPausa => 'En pausa',
            self::Finalizada => 'Finalizada',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
