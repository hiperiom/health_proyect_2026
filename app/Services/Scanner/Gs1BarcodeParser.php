<?php

declare(strict_types=1);

namespace App\Services\Scanner;

use Carbon\CarbonImmutable;

final readonly class Gs1BarcodeParser
{
    private const GS = "\x1D";

    /** @var array<int|string, int> */
    private const FIXED_LENGTH_AIS = [
        '00' => 18,
        '01' => 14,
        '02' => 14,
        '11' => 6,
        '13' => 6,
        '15' => 6,
        '17' => 6,
    ];

    /** @var array<int|string, int> */
    private const VARIABLE_LENGTH_AIS = [
        '10' => 20,
        '21' => 20,
        '30' => 8,
        '37' => 8,
    ];

    public function parse(string $rawCode): Gs1ParseResult
    {
        $trimmed = trim($rawCode, " \t\r\n");
        $stripped = $this->stripSymbologyIdentifier($trimmed);

        /** @var array<int|string, string> $ais */
        $ais = [];

        if (str_contains($stripped, '(')) {
            $ais = $this->parseParenthesized($stripped);
        } elseif ($this->looksLikeRawGs1($stripped)) {
            $ais = $this->parseRawGs1($stripped);
        }

        if ($ais === []) {
            return new Gs1ParseResult(
                isGs1: false,
                gtin: null,
                lot: null,
                expiryDate: null,
                rawExpiry: null,
                serial: null,
                productionDate: null,
                ais: [],
            );
        }

        $rawExpiry = $this->aiValue($ais, '17');
        $rawProduction = $this->aiValue($ais, '11');

        return new Gs1ParseResult(
            isGs1: true,
            gtin: $this->aiValue($ais, '01') ?? $this->aiValue($ais, '02'),
            lot: $this->aiValue($ais, '10'),
            expiryDate: $rawExpiry !== null ? $this->parseGs1Date($rawExpiry) : null,
            rawExpiry: $rawExpiry,
            serial: $this->aiValue($ais, '21'),
            productionDate: $rawProduction !== null ? $this->parseGs1Date($rawProduction) : null,
            ais: $ais,
        );
    }

    /**
     * @param  array<int|string, string>  $ais
     */
    private function aiValue(array $ais, string $code): ?string
    {
        if (array_key_exists($code, $ais)) {
            return $ais[$code];
        }

        $intKey = (int) $code;

        if ((string) $intKey === $code && array_key_exists($intKey, $ais)) {
            return $ais[$intKey];
        }

        return null;
    }

    public function extractCommercialGtin(string $rawCode): ?string
    {
        $trimmed = trim($rawCode, " \t\r\n");

        if (preg_match('/^\d{8}$|^\d{12,14}$/', $trimmed) !== 1) {
            return null;
        }

        return str_pad($trimmed, 14, '0', STR_PAD_LEFT);
    }

    private function stripSymbologyIdentifier(string $code): string
    {
        if (preg_match('/^\](?:C1|d2|e0|Q3)(.+)$/s', $code, $matches) === 1) {
            return $matches[1];
        }

        return $code;
    }

    /**
     * @return array<int|string, string>
     */
    private function parseParenthesized(string $code): array
    {
        $ais = [];
        $pattern = '/\((\d{2,4})\)([^(\x1D]+)/';

        if (preg_match_all($pattern, $code, $matches, PREG_SET_ORDER) < 1) {
            return [];
        }

        $reconstructedLength = 0;

        foreach ($matches as $match) {
            $ai = $match[1];
            $value = trim($match[2], self::GS." \t\r\n");

            if ($value === '') {
                continue;
            }

            if (! array_key_exists($ai, self::FIXED_LENGTH_AIS) && ! array_key_exists($ai, self::VARIABLE_LENGTH_AIS) && count($matches) < 2) {
                return [];
            }

            $ais[$ai] = $value;
            $reconstructedLength += strlen($match[0]);
        }

        if ($ais === [] || $reconstructedLength < 4) {
            return [];
        }

        return $ais;
    }

    private function looksLikeRawGs1(string $code): bool
    {
        if (str_contains($code, self::GS)) {
            return preg_match('/^(?:00|01|02|10|11|13|15|17|21|30|37)/', $code) === 1;
        }

        // Standard GS1-128 / DataMatrix without explicit FNC1 typically starts with AI (01) + 14 digits followed by another AI.
        if (preg_match('/^01\d{14}(?:10|11|13|15|17|21|30|37)/', $code) === 1) {
            return true;
        }

        return preg_match('/^(?:17|11|13|15)\d{6}(?:01|10|21)/', $code) === 1;
    }

    /**
     * @return array<int|string, string>
     */
    private function parseRawGs1(string $code): array
    {
        $ais = [];
        $length = strlen($code);
        $cursor = 0;

        while ($cursor < $length) {
            if ($code[$cursor] === self::GS) {
                $cursor++;

                continue;
            }

            if ($cursor + 2 > $length) {
                break;
            }

            $ai = substr($code, $cursor, 2);

            if (isset(self::FIXED_LENGTH_AIS[$ai])) {
                $dataLength = self::FIXED_LENGTH_AIS[$ai];
                $cursor += 2;
                $value = substr($code, $cursor, $dataLength);

                if (strlen($value) < $dataLength || ! ctype_digit($value)) {
                    break;
                }

                $ais[$ai] = $value;
                $cursor += $dataLength;

                continue;
            }

            if (isset(self::VARIABLE_LENGTH_AIS[$ai])) {
                $maxLength = self::VARIABLE_LENGTH_AIS[$ai];
                $cursor += 2;
                $gsPosition = strpos($code, self::GS, $cursor);

                if ($gsPosition !== false) {
                    $rawSegment = substr($code, $cursor, $gsPosition - $cursor);
                    $ais[$ai] = substr($rawSegment, 0, $maxLength);
                    $cursor = $gsPosition + 1;

                    continue;
                }

                $ais[$ai] = substr($code, $cursor, $maxLength);
                break;
            }

            break;
        }

        return $ais;
    }

    private function parseGs1Date(string $yymmdd): ?CarbonImmutable
    {
        if (preg_match('/^(\d{2})(\d{2})(\d{2})$/', $yymmdd, $matches) !== 1) {
            return null;
        }

        $year = 2000 + (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];

        if ($month < 1 || $month > 12) {
            return null;
        }

        // Per GS1 spec, DD=00 means the last day of the stated month.
        if ($day === 0) {
            return CarbonImmutable::createFromDate($year, $month, 1)->endOfMonth();
        }

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return CarbonImmutable::createFromDate($year, $month, $day);
    }
}
