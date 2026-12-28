<?php

namespace App\Enums;

enum EmergencyPatientMode: string
{
    case Existing = 'existing';
    case QuickRegister = 'quick_register';
    case Unidentified = 'unidentified';

    public function label(): string
    {
        return match ($this) {
            self::Existing => 'Paciente registrado',
            self::QuickRegister => 'Registro rápido en el acto',
            self::Unidentified => 'No identificado (NN temporal)',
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
