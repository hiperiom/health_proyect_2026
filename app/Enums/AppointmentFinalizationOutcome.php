<?php

declare(strict_types=1);

namespace App\Enums;

enum AppointmentFinalizationOutcome: string
{
    case Definitive = 'definitive';
    case FollowupReferred = 'followup_referred';

    public function label(): string
    {
        return match ($this) {
            self::Definitive => 'Finalización definitiva',
            self::FollowupReferred => 'Finalizada con cita sucesiva',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
