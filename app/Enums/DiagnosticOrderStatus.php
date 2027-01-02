<?php

declare(strict_types=1);

namespace App\Enums;

enum DiagnosticOrderStatus: string
{
    case Ordered = 'ordered';
    case SampleCollected = 'sample_collected';
    case Preliminary = 'preliminary';
    case Final = 'final';
    case Amended = 'amended';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Ordered => 'Orden Emitida',
            self::SampleCollected => 'Muestra Tomada',
            self::Preliminary => 'Resultado Preliminar',
            self::Final => 'Resultado Final',
            self::Amended => 'Enmendado',
            self::Cancelled => 'Cancelada',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
