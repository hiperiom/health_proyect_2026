<?php

declare(strict_types=1);

namespace App\Enums;

enum RelativeDelegationReason: string
{
    case PhysicalDisability = 'incapacidad_fisica';
    case OlderAdult = 'adulto_mayor';
    case CognitiveCondition = 'condicion_cognitiva';
    case DigitalGap = 'brecha_digital';
    case Other = 'otro';

    public function label(): string
    {
        return match ($this) {
            self::PhysicalDisability => 'Incapacidad física o motora',
            self::OlderAdult => 'Adulto mayor asistido',
            self::CognitiveCondition => 'Condición cognitiva o médica',
            self::DigitalGap => 'Limitación de acceso o brecha digital',
            self::Other => 'Otro motivo justificado',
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

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
