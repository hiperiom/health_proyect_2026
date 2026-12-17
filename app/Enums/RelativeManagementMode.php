<?php

declare(strict_types=1);

namespace App\Enums;

enum RelativeManagementMode: string
{
    case LinkedOnly = 'linked_only';
    case MinorDependent = 'minor_dependent';
    case DelegatedAdult = 'delegated_adult';

    public function label(): string
    {
        return match ($this) {
            self::LinkedOnly => 'Solo vínculo familiar',
            self::MinorDependent => 'Menor dependiente',
            self::DelegatedAdult => 'Gestión delegada',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
