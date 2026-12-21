<?php

namespace Database\Seeders;

use App\Enums\NonWorkingDayType;
use App\Models\NonWorkingDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class NonWorkingDaySeeder extends Seeder
{
    public function run(): void
    {
        $year = now()->year;
        $holidays = [
            ...self::holidaysForYear($year),
            ...self::movableHolidaysForYear($year + 1),
        ];

        foreach ($holidays as $holiday) {
            $existing = NonWorkingDay::query()
                ->whereDate('date', $holiday['date'])
                ->where('title', $holiday['title'])
                ->whereNull('medical_specialty_id')
                ->whereNull('doctor_id')
                ->first();

            $attributes = [
                'date' => $holiday['date'],
                'title' => $holiday['title'],
                'type' => $holiday['type'],
                'medical_specialty_id' => null,
                'doctor_id' => null,
                'is_recurring' => $holiday['is_recurring'],
                'notes' => $holiday['notes'],
                'created_by_user_id' => null,
            ];

            if ($existing) {
                $existing->update($attributes);
            } else {
                NonWorkingDay::query()->create($attributes);
            }
        }
    }

    /**
     * Return only the 4 movable national holidays (Carnival and Holy Week)
     * for the requested calendar year, preventing duplication of recurring fixed dates.
     *
     * @return list<array{date: string, title: string, type: string, is_recurring: bool, notes: string}>
     */
    public static function movableHolidaysForYear(int $year): array
    {
        return array_values(array_filter(
            self::holidaysForYear($year),
            static fn (array $holiday): bool => ! $holiday['is_recurring'],
        ));
    }

    /**
     * Return the 14 official Venezuelan national non-working days (LOTTT Art. 184 & Ley de Fiestas Nacionales)
     * for the requested calendar year, including movable Carnival and Holy Week dates.
     *
     * @return list<array{date: string, title: string, type: string, is_recurring: bool, notes: string}>
     */
    public static function holidaysForYear(int $year): array
    {
        $easter = self::easterSunday($year);

        return [
            [
                'date' => sprintf('%04d-01-01', $year),
                'title' => 'Año Nuevo',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Feriado nacional obligatorio en Venezuela (LOTTT Art. 184).',
            ],
            [
                'date' => $easter->subDays(48)->toDateString(),
                'title' => 'Lunes de Carnaval',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => false,
                'notes' => 'Feriado nacional móvil en Venezuela (LOTTT Art. 184).',
            ],
            [
                'date' => $easter->subDays(47)->toDateString(),
                'title' => 'Martes de Carnaval',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => false,
                'notes' => 'Feriado nacional móvil en Venezuela (LOTTT Art. 184).',
            ],
            [
                'date' => $easter->subDays(3)->toDateString(),
                'title' => 'Jueves Santo',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => false,
                'notes' => 'Feriado nacional móvil de Semana Santa en Venezuela (LOTTT Art. 184).',
            ],
            [
                'date' => $easter->subDays(2)->toDateString(),
                'title' => 'Viernes Santo',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => false,
                'notes' => 'Feriado nacional móvil de Semana Santa en Venezuela (LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-04-19', $year),
                'title' => 'Declaración de la Independencia',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Fiesta nacional en Venezuela — 19 de abril de 1810 (Ley de Fiestas Nacionales / LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-05-01', $year),
                'title' => 'Día del Trabajador',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Feriado nacional obligatorio en Venezuela — 1 de mayo (LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-06-24', $year),
                'title' => 'Batalla de Carabobo',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Fiesta nacional en Venezuela — 24 de junio de 1821 (Ley de Fiestas Nacionales / LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-07-05', $year),
                'title' => 'Día de la Independencia',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Fiesta nacional en Venezuela — Firma del Acta de Independencia, 5 de julio de 1811 (LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-07-24', $year),
                'title' => 'Natalicio del Libertador Simón Bolívar',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Fiesta nacional en Venezuela — 24 de julio de 1783 (Ley de Fiestas Nacionales / LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-10-12', $year),
                'title' => 'Día de la Resistencia Indígena',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Fiesta nacional en Venezuela — 12 de octubre (Ley de Fiestas Nacionales / LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-12-24', $year),
                'title' => 'Víspera de Navidad',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Nochebuena / Víspera de Navidad — Feriado nacional obligatorio en Venezuela, 24 de diciembre (LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-12-25', $year),
                'title' => 'Navidad',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Feriado nacional obligatorio en Venezuela — 25 de diciembre (LOTTT Art. 184).',
            ],
            [
                'date' => sprintf('%04d-12-31', $year),
                'title' => 'Fin de Año',
                'type' => NonWorkingDayType::Holiday->value,
                'is_recurring' => true,
                'notes' => 'Feriado nacional obligatorio en Venezuela — 31 de diciembre (LOTTT Art. 184).',
            ],
        ];
    }

    /**
     * Compute Gregorian Easter Sunday using the Meeus/Jones/Butcher algorithm.
     */
    protected static function easterSunday(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::createFromDate($year, $month, $day)->startOfDay();
    }
}
