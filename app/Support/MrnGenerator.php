<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Generates and verifies international-standard Medical Record Numbers (MRN)
 * following ISO/TS 22220 and HL7 FHIR identifier best practices:
 *
 *   HCE-YYYY-NNNNNN-C
 *
 * Where:
 *  - HCE     = Institutional assigning authority prefix
 *  - YYYY    = Opening year
 *  - NNNNNN  = 6-digit zero-padded sequence within the year
 *  - C       = Luhn Mod-10 check digit computed over YYYYNNNNNN
 */
class MrnGenerator
{
    public const PREFIX = 'HCE';

    /**
     * Generate the next unique MRN for the given year atomically using the
     * `mrn_sequences` table with pessimistic locking.
     */
    public static function generate(?int $year = null): string
    {
        $year = $year ?? (int) now()->format('Y');

        return DB::transaction(static function () use ($year): string {
            $sequenceRow = DB::table('mrn_sequences')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if ($sequenceRow === null) {
                $prefixWithYear = sprintf('%s-%04d-', self::PREFIX, $year);
                $latestMrn = DB::table('medical_records')
                    ->where('mrn', 'like', $prefixWithYear.'%')
                    ->orderByDesc('mrn')
                    ->value('mrn');

                $maxSequence = 0;

                if (is_string($latestMrn) && preg_match('/^HCE-\d{4}-(\d{6})-\d$/', $latestMrn, $matches) === 1) {
                    $maxSequence = (int) $matches[1];
                }

                DB::table('mrn_sequences')->insertOrIgnore([
                    'year' => $year,
                    'last_sequence' => $maxSequence,
                    'updated_at' => now(),
                ]);

                $sequenceRow = DB::table('mrn_sequences')
                    ->where('year', $year)
                    ->lockForUpdate()
                    ->first();
            }

            $nextSequence = ((int) ($sequenceRow->last_sequence ?? 0)) + 1;

            do {
                $mrn = self::format($year, $nextSequence);
                $exists = DB::table('medical_records')->where('mrn', $mrn)->exists();

                if ($exists) {
                    $nextSequence++;
                }
            } while ($exists);

            DB::table('mrn_sequences')
                ->where('year', $year)
                ->update([
                    'last_sequence' => $nextSequence,
                    'updated_at' => now(),
                ]);

            return $mrn;
        });
    }

    /**
     * Format an MRN from year and sequence with its Luhn Mod-10 check digit.
     */
    public static function format(int $year, int $sequence): string
    {
        $paddedYear = sprintf('%04d', $year);
        $paddedSeq = sprintf('%06d', $sequence);
        $checkDigit = self::computeLuhnDigit($paddedYear.$paddedSeq);

        return sprintf('%s-%s-%s-%d', self::PREFIX, $paddedYear, $paddedSeq, $checkDigit);
    }

    /**
     * Verify structural validity and Luhn Mod-10 check digit of an MRN.
     */
    public static function verify(string $mrn): bool
    {
        if (preg_match('/^HCE-(\d{4})-(\d{6})-(\d)$/', trim($mrn), $matches) !== 1) {
            return false;
        }

        $expected = self::computeLuhnDigit($matches[1].$matches[2]);

        return (int) $matches[3] === $expected;
    }

    /**
     * Compute a Luhn Mod-10 check digit for a numeric payload string.
     */
    public static function computeLuhnDigit(string $numericPayload): int
    {
        $digits = array_map('intval', str_split($numericPayload));
        $sum = 0;
        $shouldDouble = true;

        for ($i = count($digits) - 1; $i >= 0; $i--) {
            $value = $digits[$i];

            if ($shouldDouble) {
                $value *= 2;
                if ($value > 9) {
                    $value -= 9;
                }
            }

            $sum += $value;
            $shouldDouble = ! $shouldDouble;
        }

        return (10 - ($sum % 10)) % 10;
    }

    /**
     * Generate a FHIR-compatible UUID v4 identifier.
     */
    public static function generateFhirUuid(): string
    {
        return Str::uuid()->toString();
    }
}
