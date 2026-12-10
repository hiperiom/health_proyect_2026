<?php

namespace App\Enums;

enum ScheduleShiftPreset: string
{
    case Morning = 'morning';
    case Afternoon = 'afternoon';
    case FullDay = 'full_day';

    public function label(): string
    {
        return match ($this) {
            self::Morning => 'Mañana',
            self::Afternoon => 'Tarde',
            self::FullDay => 'Todo el día',
        };
    }

    /**
     * @return array{start_time: string, end_time: string, break_start_time: string|null, break_end_time: string|null}
     */
    public function defaults(): array
    {
        return match ($this) {
            self::Morning => [
                'start_time' => '08:00',
                'end_time' => '12:00',
                'break_start_time' => null,
                'break_end_time' => null,
            ],
            self::Afternoon => [
                'start_time' => '13:00',
                'end_time' => '17:00',
                'break_start_time' => null,
                'break_end_time' => null,
            ],
            self::FullDay => [
                'start_time' => '08:00',
                'end_time' => '16:00',
                'break_start_time' => '12:00',
                'break_end_time' => '13:00',
            ],
        };
    }

    /**
     * @return list<array{value: string, label: string, startTime: string, endTime: string, breakStartTime: string|null, breakEndTime: string|null}>
     */
    public static function options(): array
    {
        return array_map(
            static function (self $case): array {
                $defaults = $case->defaults();

                return [
                    'value' => $case->value,
                    'label' => $case->label(),
                    'startTime' => $defaults['start_time'],
                    'endTime' => $defaults['end_time'],
                    'breakStartTime' => $defaults['break_start_time'],
                    'breakEndTime' => $defaults['break_end_time'],
                ];
            },
            self::cases(),
        );
    }
}
