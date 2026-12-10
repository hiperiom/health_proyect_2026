<?php

namespace App\Enums;

enum RoomGenderPolicy: string
{
    case Any = 'any';
    case Female = 'female';
    case Male = 'male';
    case Pediatric = 'pediatric';

    public function label(): string
    {
        return match ($this) {
            self::Any => 'Indistinto',
            self::Female => 'Solo Femenino',
            self::Male => 'Solo Masculino',
            self::Pediatric => 'Pediátrico',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
