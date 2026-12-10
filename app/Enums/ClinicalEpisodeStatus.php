<?php

namespace App\Enums;

enum ClinicalEpisodeStatus: string
{
    case Open = 'open';
    case InFollowup = 'in_followup';
    case Resolved = 'resolved';
    case Referred = 'referred';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierto',
            self::InFollowup => 'En seguimiento',
            self::Resolved => 'Resuelto / Alta',
            self::Referred => 'Referido a especialista',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
