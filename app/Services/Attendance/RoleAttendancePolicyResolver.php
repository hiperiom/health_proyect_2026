<?php

declare(strict_types=1);

namespace App\Services\Attendance;

final readonly class RoleAttendancePolicyResolver
{
    /**
     * @return array{
     *     lateToleranceMinutes: int,
     *     maxPauseMinutes: int,
     *     maxShiftHours: int,
     *     enforceScheduledShift: bool,
     *     enforceServiceArea: bool,
     *     allowCoverageOverride: bool
     * }
     */
    public function forRole(string $roleSlug): array
    {
        return match ($roleSlug) {
            'doctor' => [
                'lateToleranceMinutes' => 15,
                'maxPauseMinutes' => 45,
                'maxShiftHours' => 24,
                'enforceScheduledShift' => true,
                'enforceServiceArea' => false,
                'allowCoverageOverride' => true,
            ],
            'enfermeria' => [
                'lateToleranceMinutes' => 10,
                'maxPauseMinutes' => 30,
                'maxShiftHours' => 14,
                'enforceScheduledShift' => true,
                'enforceServiceArea' => true,
                'allowCoverageOverride' => true,
            ],
            'asistencial' => [
                'lateToleranceMinutes' => 10,
                'maxPauseMinutes' => 30,
                'maxShiftHours' => 12,
                'enforceScheduledShift' => true,
                'enforceServiceArea' => true,
                'allowCoverageOverride' => true,
            ],
            'administrador', 'superusuario' => [
                'lateToleranceMinutes' => 20,
                'maxPauseMinutes' => 45,
                'maxShiftHours' => 14,
                'enforceScheduledShift' => false,
                'enforceServiceArea' => false,
                'allowCoverageOverride' => true,
            ],
            default => [
                'lateToleranceMinutes' => 10,
                'maxPauseMinutes' => 30,
                'maxShiftHours' => 12,
                'enforceScheduledShift' => true,
                'enforceServiceArea' => true,
                'allowCoverageOverride' => true,
            ],
        };
    }
}
