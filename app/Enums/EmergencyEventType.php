<?php

namespace App\Enums;

enum EmergencyEventType: string
{
    case TrafficAccident = 'traffic_accident';
    case TraumaInjury = 'trauma_injury';
    case FirstAid = 'first_aid';
    case Cardiopulmonary = 'cardiopulmonary';
    case Intoxication = 'intoxication';
    case ObstetricPediatric = 'obstetric_pediatric';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::TrafficAccident => 'Accidente de Tránsito',
            self::TraumaInjury => 'Traumatismo / Herida',
            self::FirstAid => 'Primeros Auxilios',
            self::Cardiopulmonary => 'Emergencia Cardiopulmonar',
            self::Intoxication => 'Intoxicación / Alergia Severa',
            self::ObstetricPediatric => 'Emergencia Obstétrica / Pediátrica',
            self::Other => 'Otra Emergencia',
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
