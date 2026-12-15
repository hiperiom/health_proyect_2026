<?php

namespace App\Enums;

enum OcrPreset: string
{
    case General = 'general';
    case VenezuelanIdCard = 'cedula_ve';
    case MedicalOrder = 'orden_medica';

    public function label(): string
    {
        return match ($this) {
            self::General => 'Documento general',
            self::VenezuelanIdCard => 'Cédula de Identidad (V/E)',
            self::MedicalOrder => 'Orden / Informe Médico',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::General => 'Extracción de texto libre en español para cualquier imagen o PDF.',
            self::VenezuelanIdCard => 'Extrae únicamente Cédula (V/E máx. 8 dígitos), Apellidos, Nombres, Fecha de Nacimiento y Estado Civil.',
            self::MedicalOrder => 'Mejora contraste de papel escaneado o PDF y detecta cédulas, fechas y teléfonos.',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::General => 'Texto libre',
            self::VenezuelanIdCard => 'Estructurado · 6 campos',
            self::MedicalOrder => 'Clínico · Realce',
        };
    }

    /**
     * @return list<string>
     */
    public function rulesSummary(): array
    {
        return match ($this) {
            self::General => [
                'Idioma Tesseract: Español (spa)',
                'Sin recorte de imagen',
                'Limpieza de saltos de línea',
            ],
            self::VenezuelanIdCard => [
                'Prefijo V o E (máx. 8 dígitos)',
                'Apellidos y Nombres en mayúsculas',
                'Fecha sobre F. NACIMIENTO (DD/MM/AA o DD/MM/AAAA)',
                'Estado civil junto a la fecha',
                'Filtro Imagick anti-escudo dorado',
            ],
            self::MedicalOrder => [
                'Realce de contraste Imagick + PSM 6',
                'Detección de cédulas V/E',
                'Detección de fechas DD/MM/AAAA',
                'Detección de teléfonos',
            ],
        };
    }

    /**
     * @return list<array{value: string, label: string, description: string, badge: string, rulesSummary: list<string>}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $preset): array => [
                'value' => $preset->value,
                'label' => $preset->label(),
                'description' => $preset->description(),
                'badge' => $preset->badge(),
                'rulesSummary' => $preset->rulesSummary(),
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
            static fn (self $preset): string => $preset->value,
            self::cases(),
        );
    }
}
