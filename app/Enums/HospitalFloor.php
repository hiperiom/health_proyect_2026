<?php

namespace App\Enums;

enum HospitalFloor: string
{
    case Ground = 'Planta Baja';
    case Floor1 = 'Piso 1';
    case Floor2 = 'Piso 2';
    case Floor3 = 'Piso 3';
    case Floor4 = 'Piso 4';
    case Floor5 = 'Piso 5';

    public function label(): string
    {
        return $this->value;
    }

    public function sortOrder(): int
    {
        return match ($this) {
            self::Ground => 0,
            self::Floor1 => 1,
            self::Floor2 => 2,
            self::Floor3 => 3,
            self::Floor4 => 4,
            self::Floor5 => 5,
        };
    }

    /**
     * @return list<array{value: string, label: string, order: int}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'order' => $case->sortOrder(),
            ],
            self::cases(),
        );
    }
}
