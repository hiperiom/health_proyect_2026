<?php

declare(strict_types=1);

namespace App\Enums;

enum ClinicalVisibility: string
{
    case PatientVisible = 'patient_visible';
    case ClinicalInternal = 'clinical_internal';

    public function label(): string
    {
        return match ($this) {
            self::PatientVisible => 'Visible para el paciente',
            self::ClinicalInternal => 'Solo equipo clínico (Interno)',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
