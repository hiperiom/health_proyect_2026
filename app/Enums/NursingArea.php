<?php

namespace App\Enums;

enum NursingArea: string
{
    case Emergency = 'emergency';
    case Hospitalization = 'hospitalization';
    case Icu = 'icu';
    case OperatingRoom = 'operating_room';
    case Outpatient = 'outpatient';
    case Pediatrics = 'pediatrics';
    case Maternity = 'maternity';
    case Laboratory = 'laboratory';

    public function label(): string
    {
        return match ($this) {
            self::Emergency => 'Emergencia / Triaje',
            self::Hospitalization => 'Hospitalización',
            self::Icu => 'UCI / Cuidados Intensivos',
            self::OperatingRoom => 'Quirófano',
            self::Outpatient => 'Consulta Externa',
            self::Pediatrics => 'Pediatría',
            self::Maternity => 'Maternidad / Obstetricia',
            self::Laboratory => 'Laboratorio / Toma de muestras',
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
