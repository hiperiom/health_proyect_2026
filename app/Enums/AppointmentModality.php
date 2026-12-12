<?php

namespace App\Enums;

enum AppointmentModality: string
{
    case InPerson = 'in_person';
    case Video = 'video';
    case Laboratory = 'laboratory';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'Consulta Presencial',
            self::Video => 'Videollamada',
            self::Laboratory => 'Entrega de Laboratorio',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::InPerson => 'Presencial',
            self::Video => 'Videollamada',
            self::Laboratory => 'Laboratorio',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::InPerson => 'Atención presencial en consultorio por orden de llegada.',
            self::Video => 'Consulta médica virtual por videollamada según orden de turno.',
            self::Laboratory => 'Toma de muestras o entrega de resultados de laboratorio.',
        };
    }

    /**
     * @return list<array{value: string, label: string, shortLabel: string, description: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'shortLabel' => $case->shortLabel(),
                'description' => $case->description(),
            ],
            self::cases(),
        );
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases(),
        );
    }
}
