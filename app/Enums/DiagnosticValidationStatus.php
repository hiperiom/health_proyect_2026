<?php

declare(strict_types=1);

namespace App\Enums;

enum DiagnosticValidationStatus: string
{
    case NotRequired = 'not_required';
    case PendingValidation = 'pending_validation';
    case Validated = 'validated';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::NotRequired => 'Institucional',
            self::PendingValidation => 'Pendiente de validación médica',
            self::Validated => 'Validado por médico',
            self::Rejected => 'Observado / Rechazado',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
