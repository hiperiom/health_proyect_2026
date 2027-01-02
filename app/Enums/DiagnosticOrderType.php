<?php

declare(strict_types=1);

namespace App\Enums;

enum DiagnosticOrderType: string
{
    case Laboratory = 'laboratory';
    case Imaging = 'imaging';
    case Pathology = 'pathology';
    case ProcedureStudy = 'procedure_study';

    public function label(): string
    {
        return match ($this) {
            self::Laboratory => 'Laboratorio',
            self::Imaging => 'Imagenología',
            self::Pathology => 'Anatomía Patológica',
            self::ProcedureStudy => 'Estudio Especial',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
