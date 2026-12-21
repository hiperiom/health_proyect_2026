<?php

namespace App\Enums;

enum EffectiveInfrastructureStatus: string
{
    case Active = 'active';
    case InactiveSelf = 'inactive_self';
    case BlockedByParent = 'blocked_by_parent';
    case InactiveAndBlocked = 'inactive_and_blocked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::InactiveSelf => 'Inactivo',
            self::BlockedByParent => 'Inactivo por padre desactivado',
            self::InactiveAndBlocked => 'Inactivo (y padre desactivado)',
        };
    }

    public function isEffectivelyActive(): bool
    {
        return $this === self::Active;
    }
}
