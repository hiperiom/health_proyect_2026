<?php

namespace App\Enums;

enum EmergencyTriageLevel: string
{
    case Level1 = 'I';
    case Level2 = 'II';
    case Level3 = 'III';
    case Level4 = 'IV';
    case Level5 = 'V';

    public function label(): string
    {
        return match ($this) {
            self::Level1 => 'Nivel I — Resucitación (Inmediato)',
            self::Level2 => 'Nivel II — Emergencia (≤ 10 min)',
            self::Level3 => 'Nivel III — Urgencia (≤ 30 min)',
            self::Level4 => 'Nivel IV — Menor Urgencia (≤ 60 min)',
            self::Level5 => 'Nivel V — No Urgente (≤ 120 min)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Level1 => 'Triaje I · Inmediato',
            self::Level2 => 'Triaje II · Crítico',
            self::Level3 => 'Triaje III · Urgente',
            self::Level4 => 'Triaje IV · Menor',
            self::Level5 => 'Triaje V · No urgente',
        };
    }

    public function colorToken(): string
    {
        return match ($this) {
            self::Level1 => 'danger',
            self::Level2 => 'warning',
            self::Level3 => 'info',
            self::Level4 => 'success',
            self::Level5 => 'secondary',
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
