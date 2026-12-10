<?php

namespace App\Enums;

enum ClinicalEpisodeType: string
{
    case Emergency = 'emergency';
    case OutpatientConsultation = 'outpatient_consultation';

    public function label(): string
    {
        return match ($this) {
            self::Emergency => 'Emergencia',
            self::OutpatientConsultation => 'Consulta Médica',
        };
    }

    public function codePrefix(): string
    {
        return match ($this) {
            self::Emergency => 'EP-EMG',
            self::OutpatientConsultation => 'EP-CON',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
