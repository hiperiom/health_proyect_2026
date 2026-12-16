<?php

declare(strict_types=1);

namespace App\Enums;

enum FamilyRelationshipType: string
{
    case Father = 'padre';
    case Mother = 'madre';
    case Child = 'hijo';

    public function label(): string
    {
        return match ($this) {
            self::Father => 'Padre',
            self::Mother => 'Madre',
            self::Child => 'Hijo',
        };
    }

    public function generation(): int
    {
        return match ($this) {
            self::Father, self::Mother => -1,
            self::Child => 1,
        };
    }

    public function sortOrder(): int
    {
        return match ($this) {
            self::Father => 1,
            self::Mother => 2,
            self::Child => 3,
        };
    }

    public function isUniquePerPatient(): bool
    {
        return match ($this) {
            self::Father, self::Mother => true,
            self::Child => false,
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
