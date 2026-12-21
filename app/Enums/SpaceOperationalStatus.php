<?php

namespace App\Enums;

enum SpaceOperationalStatus: string
{
    case Available = 'available';
    case Occupied = 'occupied';
    case Reserved = 'reserved';
    case Cleaning = 'cleaning';
    case Sterilizing = 'sterilizing';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::Occupied => 'Ocupado',
            self::Reserved => 'Reservado',
            self::Cleaning => 'En limpieza',
            self::Sterilizing => 'En esterilización',
            self::Maintenance => 'Mantenimiento',
        };
    }

    public function isAssignable(): bool
    {
        return $this === self::Available;
    }

    /**
     * @return list<self>
     */
    public static function allowedCasesForSpaceType(FacilitySpaceType $spaceType): array
    {
        return match ($spaceType) {
            FacilitySpaceType::OperatingRoom, FacilitySpaceType::Laboratory => self::cases(),
            FacilitySpaceType::Room, FacilitySpaceType::Office, FacilitySpaceType::Cubicle => [
                self::Available,
                self::Occupied,
                self::Reserved,
                self::Cleaning,
                self::Maintenance,
            ],
        };
    }

    /**
     * @return list<string>
     */
    public static function allowedValuesForSpaceType(FacilitySpaceType $spaceType): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::allowedCasesForSpaceType($spaceType),
        );
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * @return list<array{value: string, label: string, isAssignable: bool}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'isAssignable' => $case->isAssignable(),
            ],
            self::cases(),
        );
    }
}
