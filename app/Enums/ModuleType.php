<?php

namespace App\Enums;

enum ModuleType: string
{
    case Crud = 'crud';
    case Query = 'consulta';
    case Registration = 'registro';
    case Update = 'actualizacion';
    case Search = 'busqueda';
    case Directory = 'directorio';

    public function label(): string
    {
        return match ($this) {
            self::Crud => 'CRUD',
            self::Query => 'Consulta',
            self::Registration => 'Registro',
            self::Update => 'Actualización',
            self::Search => 'Búsqueda',
            self::Directory => 'Directorio',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Crud => 'bg-primary/10 text-primary',
            self::Query => 'bg-sky-500/15 text-sky-700 dark:text-sky-400',
            self::Registration => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400',
            self::Update => 'bg-amber-500/15 text-amber-700 dark:text-amber-400',
            self::Search => 'bg-violet-500/15 text-violet-700 dark:text-violet-400',
            self::Directory => 'bg-teal-500/15 text-teal-700 dark:text-teal-400',
        };
    }

    /**
     * @return list<array{value: string, label: string, badgeClass: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
                'badgeClass' => $case->badgeClass(),
            ],
            self::cases(),
        );
    }
}
