<?php

namespace App\Enums;

enum EmploymentType: string
{
    case Permanent = 'permanent';
    case Contract = 'contract';
    case OnCallSubstitute = 'on_call_substitute';
    case Internship = 'internship';

    public function label(): string
    {
        return match ($this) {
            self::Permanent => 'Planta / Fijo',
            self::Contract => 'Contratado',
            self::OnCallSubstitute => 'Suplente / Guardia',
            self::Internship => 'Pasantía',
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
