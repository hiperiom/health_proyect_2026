<?php

namespace App\Enums;

enum EmergencyCareStatus: string
{
    case InAttention = 'in_attention';
    case Observation = 'observation';
    case Stabilized = 'stabilized';
    case Discharged = 'discharged';
    case Hospitalized = 'hospitalized';
    case Transferred = 'transferred';
    case Referred = 'referred';
    case Deceased = 'deceased';

    public function label(): string
    {
        return match ($this) {
            self::InAttention => 'En Atención',
            self::Observation => 'En Observación',
            self::Stabilized => 'Estabilizado',
            self::Discharged => 'Alta Médica',
            self::Hospitalized => 'Hospitalizado',
            self::Transferred => 'Trasladado',
            self::Referred => 'Referido a Especialista',
            self::Deceased => 'Fallecido',
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Discharged,
            self::Transferred,
            self::Deceased,
        ], true);
    }

    public function toClinicalEpisodeStatus(): ClinicalEpisodeStatus
    {
        return match ($this) {
            self::InAttention => ClinicalEpisodeStatus::Open,
            self::Observation, self::Stabilized, self::Hospitalized => ClinicalEpisodeStatus::InFollowup,
            self::Referred, self::Transferred => ClinicalEpisodeStatus::Referred,
            self::Discharged, self::Deceased => ClinicalEpisodeStatus::Resolved,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
