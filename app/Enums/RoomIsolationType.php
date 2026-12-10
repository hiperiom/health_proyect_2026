<?php

namespace App\Enums;

enum RoomIsolationType: string
{
    case None = 'none';
    case Contact = 'contact';
    case Droplet = 'droplet';
    case Airborne = 'airborne';
    case Protective = 'protective';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Estándar (Sin aislamiento)',
            self::Contact => 'Aislamiento de contacto',
            self::Droplet => 'Aislamiento por gotículas',
            self::Airborne => 'Aislamiento aéreo (Presión negativa)',
            self::Protective => 'Aislamiento protector',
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
