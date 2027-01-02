<?php

declare(strict_types=1);

namespace App\Enums;

enum ClinicalRecordStatus: string
{
    case Draft = 'draft';
    case Signed = 'signed';
    case Amended = 'amended';
    case EnteredInError = 'entered_in_error';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Signed => 'Firmado / Cerrado',
            self::Amended => 'Enmendado (Adenda)',
            self::EnteredInError => 'Anulado por Error',
        };
    }

    public function isImmutable(): bool
    {
        return $this !== self::Draft;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
