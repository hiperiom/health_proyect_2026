<?php

declare(strict_types=1);

namespace App\Enums;

enum MedicalHistoryCategory: string
{
    case Personal = 'personal';
    case Family = 'family';
    case Pathological = 'pathological';
    case Surgical = 'surgical';
    case Hospitalization = 'hospitalization';
    case Pharmacological = 'pharmacological';
    case Immunization = 'immunization';

    public function label(): string
    {
        return match ($this) {
            self::Personal => 'Personal',
            self::Family => 'Familiar',
            self::Pathological => 'Patológico',
            self::Surgical => 'Quirúrgico',
            self::Hospitalization => 'Hospitalización previa',
            self::Pharmacological => 'Farmacológico',
            self::Immunization => 'Vacunación',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
