<?php

declare(strict_types=1);

namespace App\Enums;

enum RelativeDelegationStatus: string
{
    case None = 'none';
    case Active = 'active';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sin delegación',
            self::Active => 'Activa',
            self::Revoked => 'Revocada',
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
