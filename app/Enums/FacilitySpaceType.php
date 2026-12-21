<?php

namespace App\Enums;

enum FacilitySpaceType: string
{
    case Room = 'room';
    case Office = 'office';
    case OperatingRoom = 'operating_room';
    case Cubicle = 'cubicle';
    case Laboratory = 'laboratory';

    public function label(): string
    {
        return match ($this) {
            self::Room => 'Habitación',
            self::Office => 'Oficina / Consultorio',
            self::OperatingRoom => 'Quirófano',
            self::Cubicle => 'Cubículo',
            self::Laboratory => 'Laboratorio',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Room => 'Habitación',
            self::Office => 'Consultorio',
            self::OperatingRoom => 'Quirófano',
            self::Cubicle => 'Cubículo',
            self::Laboratory => 'Laboratorio',
        };
    }

    public function pluralLabel(): string
    {
        return match ($this) {
            self::Room => 'Habitaciones',
            self::Office => 'Oficinas / Consultorios',
            self::OperatingRoom => 'Quirófanos',
            self::Cubicle => 'Cubículos',
            self::Laboratory => 'Laboratorios',
        };
    }

    public function defaultCapacity(): int
    {
        return match ($this) {
            self::Room => 1,
            self::Office => 1,
            self::OperatingRoom => 1,
            self::Cubicle => 1,
            self::Laboratory => 2,
        };
    }

    public function defaultBookable(): bool
    {
        return $this->isSchedulableType();
    }

    public function isSchedulableType(): bool
    {
        return match ($this) {
            self::Office, self::Cubicle, self::Laboratory => true,
            self::Room, self::OperatingRoom => false,
        };
    }

    /**
     * @return list<string>
     */
    public static function schedulableValues(): array
    {
        return [
            self::Office->value,
            self::Cubicle->value,
            self::Laboratory->value,
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * @return list<array{value: string, label: string, shortLabel: string, pluralLabel: string, defaultCapacity: int, defaultBookable: bool, isSchedulableType: bool}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'shortLabel' => $case->shortLabel(),
                'pluralLabel' => $case->pluralLabel(),
                'defaultCapacity' => $case->defaultCapacity(),
                'defaultBookable' => $case->defaultBookable(),
                'isSchedulableType' => $case->isSchedulableType(),
            ],
            self::cases(),
        );
    }
}
