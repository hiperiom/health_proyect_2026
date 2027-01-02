<?php

declare(strict_types=1);

namespace App\Enums;

enum AddendumReasonType: string
{
    case Clarification = 'clarification';
    case Correction = 'correction';
    case LateEntry = 'late_entry';
    case Retraction = 'retraction';

    public function label(): string
    {
        return match ($this) {
            self::Clarification => 'Aclaratoria',
            self::Correction => 'Corrección',
            self::LateEntry => 'Nota Tardía',
            self::Retraction => 'Anulación / Retractación',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
