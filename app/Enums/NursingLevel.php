<?php

namespace App\Enums;

enum NursingLevel: string
{
    case Auxiliary = 'auxiliary';
    case Tsu = 'tsu';
    case Bachelor = 'bachelor';
    case Specialist = 'specialist';

    public function label(): string
    {
        return match ($this) {
            self::Auxiliary => 'Auxiliar de Enfermería',
            self::Tsu => 'TSU en Enfermería',
            self::Bachelor => 'Licenciado/a en Enfermería',
            self::Specialist => 'Especialista / Magíster',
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
