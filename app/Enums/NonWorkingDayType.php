<?php

namespace App\Enums;

enum NonWorkingDayType: string
{
    case Holiday = 'holiday';
    case MedicalVacation = 'medical_vacation';
    case AdministrativeBlock = 'administrative_block';

    public function label(): string
    {
        return match ($this) {
            self::Holiday => 'Día festivo / Feriado',
            self::MedicalVacation => 'Vacaciones médicas',
            self::AdministrativeBlock => 'Bloqueo administrativo',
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
