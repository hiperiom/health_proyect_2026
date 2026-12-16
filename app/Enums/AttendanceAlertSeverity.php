<?php

declare(strict_types=1);

namespace App\Enums;

enum AttendanceAlertSeverity: string
{
    case Info = 'info';
    case Warning = 'warning';
    case High = 'high';

    public function label(): string
    {
        return match ($this) {
            self::Info => 'Informativa',
            self::Warning => 'Advertencia',
            self::High => 'Alta',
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
