<?php

namespace App\Services\Ocr\Parsers;

class MedicalOrderParser
{
    /**
     * Extract common clinical identifiers (Venezuelan IDs, dates and phones) from medical orders/reports.
     *
     * @return array{
     *     cedulas: list<string>,
     *     fechas: list<string>,
     *     telefonos: list<string>
     * }
     */
    public function parse(string $rawText): array
    {
        $cedulas = [];

        if (preg_match_all('/(?:^|[^\pL\pN])([VE])[\s.\-:]*(\d{1,3}(?:[.\s,]\d{3}){1,2}|\d{5,9})(?!\d)/iu', $rawText, $idMatches, PREG_SET_ORDER)) {
            foreach ($idMatches as $match) {
                $digits = preg_replace('/\D/', '', $match[2]) ?? '';

                if (strlen($digits) >= 5 && strlen($digits) <= 8) {
                    $cedulas[] = strtoupper($match[1]).'-'.$digits;
                }
            }
        }

        $fechas = [];

        if (preg_match_all('/\b(0?[1-9]|[12]\d|3[01])\s*[\/\-]\s*(0?[1-9]|1[0-2])\s*[\/\-]\s*((?:19|20)\d{2})\b/u', $rawText, $dateMatches, PREG_SET_ORDER)) {
            foreach ($dateMatches as $match) {
                $fechas[] = sprintf('%02d/%02d/%s', (int) $match[1], (int) $match[2], $match[3]);
            }
        }

        $telefonos = [];

        if (preg_match_all('/(?:\+?58[\s\-]?|0)(?:4(?:12|14|16|24|26)|2\d{2})[\s\-]?\d{3}[\s\-]?\d{2}[\s\-]?\d{2}\b/u', $rawText, $phoneMatches)) {
            foreach ($phoneMatches[0] as $phone) {
                $telefonos[] = trim(preg_replace('/\s+/', ' ', $phone) ?? $phone);
            }
        }

        return [
            'cedulas' => array_values(array_unique($cedulas)),
            'fechas' => array_values(array_unique($fechas)),
            'telefonos' => array_values(array_unique($telefonos)),
        ];
    }
}
