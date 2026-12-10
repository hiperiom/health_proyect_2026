<?php

namespace App\Enums;

enum HospitalRoomType: string
{
    case Individual = 'individual';
    case SemiPrivate = 'semi_private';
    case Shared = 'shared';
    case VipSuite = 'vip_suite';
    case Icu = 'icu';
    case Isolation = 'isolation';
    case Pediatric = 'pediatric';
    case Maternity = 'maternity';
    case Observation = 'observation';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Individual / Privada',
            self::SemiPrivate => 'Semiprivada',
            self::Shared => 'Compartida / Pabellón',
            self::VipSuite => 'Suite VIP',
            self::Icu => 'UCI / Cuidados Intensivos',
            self::Isolation => 'Aislamiento',
            self::Pediatric => 'Pediátrica',
            self::Maternity => 'Maternidad / Postparto',
            self::Observation => 'Observación / Emergencia',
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
}
