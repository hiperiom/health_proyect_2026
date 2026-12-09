<?php

namespace App\Enums;

enum WorkShift: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case Night = 'night';
    case Rotating = 'rotating';

    public function label(): string
    {
        return match ($this) {
            self::Morning => 'Mañana (Diurno)',
            self::Afternoon => 'Tarde (Vespertino)',
            self::Night => 'Nocturno',
            self::Rotating => 'Rotativo / Guardias',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
