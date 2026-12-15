<?php

namespace App\Services\Ocr\Parsers;

class VenezuelanIdCardParser
{
    private const CIVIL_STATUS_PATTERN = 'SOLTERO|SOLTERA|CASADO|CASADA|DIVORCIADO|DIVORCIADA|VIUDO|VIUDA|CONCUBINO|CONCUBINA';

    private const DATE_PATTERN = '(0?[1-9]|[12]\d|3[01])\s*[\/\-.,]\s*(0?[1-9]|1[0-2])\s*[\/\-.,]\s*((?:19|20)\d{2}|\d{2})';

    /**
     * Words that can appear in uppercase on a Venezuelan ID card and must not be mistaken for names.
     *
     * @var list<string>
     */
    private const NON_NAME_WORDS = [
        'REPUBLICA',
        'BOLIVARIANA',
        'VENEZUELA',
        'VENEZOLANO',
        'VENEZOLANA',
        'CEDULA',
        'IDENTIDAD',
        'DIRECTOR',
        'TITULAR',
        'FIRMA',
        'NACIMIENTO',
        'EXPEDICION',
        'VENCIMIENTO',
        'CIVIL',
        'SOLTERO',
        'SOLTERA',
        'CASADO',
        'CASADA',
        'DIVORCIADO',
        'DIVORCIADA',
        'VIUDO',
        'VIUDA',
        'CONCUBINO',
        'CONCUBINA',
    ];

    /**
     * Extract structured Venezuelan ID card fields from raw OCR text.
     *
     * @return array{
     *     nacionalidad: string|null,
     *     cedula: string|null,
     *     cedula_formateada: string|null,
     *     apellidos: string|null,
     *     nombres: string|null,
     *     fecha_nacimiento: string|null,
     *     estado_civil: string|null
     * }
     */
    public function parse(string $rawText): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $rawText);
        $lines = array_values(array_filter(
            array_map(static fn (string $line): string => trim($line), explode("\n", $normalized)),
            static fn (string $line): bool => $line !== '',
        ));

        [$nacionalidad, $cedulaDigits, $cedulaFormatted, $idLineIndex] = $this->extractIdNumber($lines, $normalized);
        [$apellidos, $apellidosLineIndex] = $this->extractSurnames($lines, $idLineIndex);
        $nombres = $this->extractGivenNames($lines, $apellidosLineIndex, $idLineIndex);
        [$fechaNacimiento, $estadoCivil] = $this->extractBirthDateAndCivilStatus($normalized, $lines);

        return [
            'nacionalidad' => $nacionalidad,
            'cedula' => $cedulaDigits,
            'cedula_formateada' => $cedulaFormatted,
            'apellidos' => $apellidos,
            'nombres' => $nombres,
            'fecha_nacimiento' => $fechaNacimiento,
            'estado_civil' => $estadoCivil,
        ];
    }

    /**
     * Format extracted fields into a concise text block for quick reading or copying.
     *
     * @param  array{
     *     nacionalidad: string|null,
     *     cedula: string|null,
     *     cedula_formateada: string|null,
     *     apellidos: string|null,
     *     nombres: string|null,
     *     fecha_nacimiento: string|null,
     *     estado_civil: string|null
     * }  $data
     */
    public function formatSummary(array $data): string
    {
        $lines = array_filter([
            $data['cedula_formateada'] !== null ? "Cédula: {$data['cedula_formateada']}" : null,
            $data['apellidos'] !== null ? "Apellidos: {$data['apellidos']}" : null,
            $data['nombres'] !== null ? "Nombres: {$data['nombres']}" : null,
            $data['fecha_nacimiento'] !== null ? "Fecha de nacimiento: {$data['fecha_nacimiento']}" : null,
            $data['estado_civil'] !== null ? "Estado civil: {$data['estado_civil']}" : null,
        ]);

        return implode("\n", $lines);
    }

    /**
     * Capture only V or E prefixed ID numbers with at most 8 digits, plus the line index.
     *
     * @param  list<string>  $lines
     * @return array{0: string|null, 1: string|null, 2: string|null, 3: int|null}
     */
    private function extractIdNumber(array $lines, string $fullText): array
    {
        $pattern = '/(?:^|[^\pL\pN])([VE])[\s.\-:]*(\d{1,3}(?:[.\s,]\d{3}){1,2}|\d{5,9})(?!\d)/iu';

        foreach ($lines as $index => $line) {
            if (! preg_match_all($pattern, $line, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $prefix = strtoupper($match[1]);
                $digits = preg_replace('/\D/', '', $match[2]) ?? '';
                $length = strlen($digits);

                if ($length >= 5 && $length <= 8) {
                    return [$prefix, $digits, "{$prefix}-{$digits}", $index];
                }
            }
        }

        if (preg_match_all($pattern, $fullText, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $prefix = strtoupper($match[1]);
                $digits = preg_replace('/\D/', '', $match[2]) ?? '';
                $length = strlen($digits);

                if ($length >= 5 && $length <= 8) {
                    return [$prefix, $digits, "{$prefix}-{$digits}", null];
                }
            }
        }

        return [null, null, null, null];
    }

    /**
     * Extract surnames from fuzzy APELLIDOS label or the line immediately beneath the ID number.
     *
     * @param  list<string>  $lines
     * @return array{0: string|null, 1: int|null}
     */
    private function extractSurnames(array $lines, ?int $idLineIndex): array
    {
        foreach ($lines as $index => $line) {
            if (! preg_match('/(?:APELLI\w*|APE[A-Z0-9]{2,8}S)\b[\s:|.\-]*(.*)$/iu', $line, $match)) {
                continue;
            }

            $sameLineCandidate = $this->extractCleanUppercaseTokens($match[1]);

            if ($sameLineCandidate !== null) {
                return [$sameLineCandidate, $index];
            }

            $nextLine = $lines[$index + 1] ?? null;

            if ($nextLine !== null && ! preg_match('/^(NOM|FIRMA|NACIM)/iu', $nextLine)) {
                $nextLineCandidate = $this->extractCleanUppercaseTokens($nextLine);

                if ($nextLineCandidate !== null) {
                    return [$nextLineCandidate, $index + 1];
                }
            }
        }

        // Positional fallback: right beneath the V/E ID line
        if ($idLineIndex !== null) {
            for ($offset = 1; $offset <= 2; $offset++) {
                $lineIndex = $idLineIndex + $offset;
                $candidateLine = $lines[$lineIndex] ?? null;

                if ($candidateLine === null || preg_match('/\d{1,2}[\/\-.,]\d{1,2}[\/\-.,]\d{2,4}/', $candidateLine)) {
                    break;
                }

                $tokens = $this->extractCleanUppercaseTokens($candidateLine);

                if ($tokens !== null) {
                    return [$tokens, $lineIndex];
                }
            }
        }

        return [null, null];
    }

    /**
     * Extract given names from fuzzy NOMBRES label or the line immediately beneath surnames.
     *
     * @param  list<string>  $lines
     */
    private function extractGivenNames(array $lines, ?int $apellidosLineIndex, ?int $idLineIndex): ?string
    {
        foreach ($lines as $index => $line) {
            if (! preg_match('/(?:NOMBR\w*|NOM[A-Z0-9]{2,6}S)\b[\s:|.\-]*(.*)$/iu', $line, $match)) {
                continue;
            }

            $sameLineCandidate = $this->extractCleanUppercaseTokens($match[1]);

            if ($sameLineCandidate !== null) {
                return $sameLineCandidate;
            }

            $nextLine = $lines[$index + 1] ?? null;

            if ($nextLine !== null && ! preg_match('/^(FIRMA|NACIM|\d{1,2}[\/\-.,]\d{1,2}[\/\-.,]\d{2,4})/iu', $nextLine)) {
                $nextLineCandidate = $this->extractCleanUppercaseTokens($nextLine);

                if ($nextLineCandidate !== null) {
                    return $nextLineCandidate;
                }
            }
        }

        // Positional fallback: directly below the surnames line (or 2 lines below ID)
        $anchorIndex = $apellidosLineIndex ?? ($idLineIndex !== null ? $idLineIndex + 1 : null);

        if ($anchorIndex !== null) {
            for ($offset = 1; $offset <= 2; $offset++) {
                $candidateLine = $lines[$anchorIndex + $offset] ?? null;

                if ($candidateLine === null || preg_match('/\d{1,2}[\/\-.,]\d{1,2}[\/\-.,]\d{2,4}/', $candidateLine)) {
                    break;
                }

                $tokens = $this->extractCleanUppercaseTokens($candidateLine);

                if ($tokens !== null) {
                    return $tokens;
                }
            }
        }

        return null;
    }

    /**
     * Extract only contiguous ALL-CAPS word sequences (2+ letters each).
     * Case-sensitive so mixed-case noise (e.g. "Gustavo Vizcaino", "Director") is discarded.
     */
    private function extractCleanUppercaseTokens(string $segment): ?string
    {
        if (! preg_match('/\b([A-ZÁÉÍÓÚÑ]{2,}(?:\s+[A-ZÁÉÍÓÚÑ]{2,}){0,3})\b/u', $segment, $match)) {
            return null;
        }

        $words = preg_split('/\s+/u', trim($match[1])) ?: [];
        $filtered = array_values(array_filter(
            $words,
            static fn (string $word): bool => ! in_array($word, self::NON_NAME_WORDS, true),
        ));

        if ($filtered === []) {
            return null;
        }

        return implode(' ', $filtered);
    }

    /**
     * Extract birth date (2-digit or 4-digit year) prioritizing the date above "F. NACIMIENTO",
     * and the civil status located beside or near it.
     *
     * @param  list<string>  $lines
     * @return array{0: string|null, 1: string|null}
     */
    private function extractBirthDateAndCivilStatus(string $text, array $lines): array
    {
        $civilStatus = $this->extractCivilStatus($text);

        // Priority 1: Anchor directly on the "F. NACIMIENTO" label and inspect the line(s) above it
        foreach ($lines as $index => $line) {
            if (! preg_match('/(?:F\.?\s*[:\-]?\s*NACIM|\bNACIM[I1L]?[E3]?NT[O0]\b)/iu', $line)) {
                continue;
            }

            $candidateLines = array_values(array_filter([
                $lines[$index - 1] ?? null,
                $lines[$index - 2] ?? null,
                $line,
            ]));

            foreach ($candidateLines as $candidateLine) {
                $dateInfo = $this->extractFirstValidDateFromText($candidateLine);

                if ($dateInfo !== null) {
                    $lineStatus = $this->extractCivilStatus($candidateLine);

                    return [$dateInfo['formatted'], $lineStatus ?? $civilStatus];
                }
            }
        }

        // Priority 2: Date + civil status appearing side by side on the same line
        $pairPattern = '/\b'.self::DATE_PATTERN.'\b[^\n]{0,25}\b('.self::CIVIL_STATUS_PATTERN.')\b/iu';

        if (preg_match($pairPattern, $text, $match)) {
            $parsedDate = $this->normalizeAndValidateDate($match[1], $match[2], $match[3]);

            if ($parsedDate !== null) {
                return [$parsedDate['formatted'], strtoupper($match[4])];
            }
        }

        // Priority 3: Fallback scanning all non-expedition/expiration lines and selecting the earliest valid date
        $detectedDates = [];

        foreach ($lines as $line) {
            if (preg_match('/EXPEDIC|VENCIM/iu', $line)) {
                continue;
            }

            if (preg_match_all('/\b'.self::DATE_PATTERN.'\b/u', $line, $dateMatches, PREG_SET_ORDER)) {
                foreach ($dateMatches as $dm) {
                    $parsedDate = $this->normalizeAndValidateDate($dm[1], $dm[2], $dm[3]);

                    if ($parsedDate !== null) {
                        $detectedDates[] = $parsedDate;
                    }
                }
            }
        }

        usort($detectedDates, static fn (array $a, array $b): int => $a['year'] <=> $b['year']);

        return [$detectedDates[0]['formatted'] ?? null, $civilStatus];
    }

    private function extractCivilStatus(string $text): ?string
    {
        if (preg_match('/\b('.self::CIVIL_STATUS_PATTERN.')\b/iu', $text, $match)) {
            return strtoupper($match[1]);
        }

        return null;
    }

    /**
     * @return array{year: int, formatted: string}|null
     */
    private function extractFirstValidDateFromText(string $text): ?array
    {
        if (! preg_match_all('/\b'.self::DATE_PATTERN.'\b/u', $text, $matches, PREG_SET_ORDER)) {
            return null;
        }

        foreach ($matches as $match) {
            $parsed = $this->normalizeAndValidateDate($match[1], $match[2], $match[3]);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    /**
     * Normalize 2-digit or 4-digit year birth dates into DD/MM/YYYY and verify calendar validity.
     *
     * @return array{year: int, formatted: string}|null
     */
    private function normalizeAndValidateDate(string $dayRaw, string $monthRaw, string $yearRaw): ?array
    {
        $day = (int) $dayRaw;
        $month = (int) $monthRaw;

        if (strlen($yearRaw) === 2) {
            $twoDigitYear = (int) $yearRaw;
            $currentTwoDigitYear = (int) date('y');
            $year = $twoDigitYear > $currentTwoDigitYear ? 1900 + $twoDigitYear : 2000 + $twoDigitYear;
        } else {
            $year = (int) $yearRaw;
        }

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return [
            'year' => $year,
            'formatted' => sprintf('%02d/%02d/%04d', $day, $month, $year),
        ];
    }
}
