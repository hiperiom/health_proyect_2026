<?php

namespace App\Enums;

use Carbon\CarbonInterface;

enum SchedulePeriod: string
{
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';
    case Bimonthly = 'bimonthly';
    case Quarterly = 'quarterly';
    case Semiannual = 'semiannual';
    case Annual = 'annual';

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'Diario',
            self::Weekly => 'Semanal',
            self::Biweekly => 'Quincenal',
            self::Monthly => 'Mensual',
            self::Bimonthly => 'Bimensual',
            self::Quarterly => 'Trimestral',
            self::Semiannual => 'Semestral',
            self::Annual => 'Anual',
        };
    }

    public function calculateEndDate(CarbonInterface $startDate): CarbonInterface
    {
        return match ($this) {
            self::Daily => $startDate->copy(),
            self::Weekly => $startDate->copy()->addDays(6),
            self::Biweekly => $startDate->copy()->addDays(13),
            self::Monthly => $startDate->copy()->addMonthNoOverflow()->subDay(),
            self::Bimonthly => $startDate->copy()->addMonthsNoOverflow(2)->subDay(),
            self::Quarterly => $startDate->copy()->addMonthsNoOverflow(3)->subDay(),
            self::Semiannual => $startDate->copy()->addMonthsNoOverflow(6)->subDay(),
            self::Annual => $startDate->copy()->addYearNoOverflow()->subDay(),
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            static fn (self $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            self::cases(),
        );
    }
}
