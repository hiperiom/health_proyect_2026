<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AttendanceAlertSeverity;
use App\Enums\AttendanceAlertStatus;
use App\Enums\AttendanceEventType;
use App\Models\StaffAttendanceDiscrepancyAlert;
use App\Models\StaffAttendanceLog;
use App\Models\StaffShift;
use App\Services\Attendance\RoleAttendancePolicyResolver;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class EvaluateAttendanceDiscrepanciesJob implements ShouldQueue
{
    use Queueable;

    private const MAX_CLIENT_CLOCK_DRIFT_SECONDS = 120;

    public function __construct(
        public readonly int $attendanceLogId,
    ) {}

    public function handle(RoleAttendancePolicyResolver $policyResolver): void
    {
        $log = StaffAttendanceLog::query()
            ->with(['staffShift', 'user'])
            ->find($this->attendanceLogId);

        if ($log === null || ! $log->event_type->isOperational()) {
            return;
        }

        $policy = $policyResolver->forRole($log->staff_role_slug);

        $this->checkClientClockDrift($log);
        $this->checkShiftAndAreaRules($log, $policy);
        $this->checkPauseAndShiftDuration($log, $policy);
    }

    private function checkClientClockDrift(StaffAttendanceLog $log): void
    {
        if ($log->client_reported_at === null) {
            return;
        }

        $driftSeconds = abs(
            $log->server_occurred_at->getTimestamp() - $log->client_reported_at->getTimestamp()
        );

        if ($driftSeconds <= self::MAX_CLIENT_CLOCK_DRIFT_SECONDS) {
            return;
        }

        $this->createAlert(
            log: $log,
            alertType: 'clock_drift',
            severity: AttendanceAlertSeverity::Info,
            summary: "Desfase detectado entre reloj del dispositivo y servidor ({$driftSeconds} s).",
            details: [
                'drift_seconds' => $driftSeconds,
                'server_occurred_at' => $log->server_occurred_at->toIso8601String(),
                'client_reported_at' => $log->client_reported_at->toIso8601String(),
            ],
        );
    }

    /**
     * @param  array{
     *     lateToleranceMinutes: int,
     *     maxPauseMinutes: int,
     *     maxShiftHours: int,
     *     enforceScheduledShift: bool,
     *     enforceServiceArea: bool,
     *     allowCoverageOverride: bool
     * }  $policy
     */
    private function checkShiftAndAreaRules(StaffAttendanceLog $log, array $policy): void
    {
        $shift = $log->staffShift;

        if ($shift === null) {
            if ($policy['enforceScheduledShift'] && ! $log->is_coverage_shift && $log->event_type === AttendanceEventType::ClockIn) {
                $this->createAlert(
                    log: $log,
                    alertType: 'unscheduled_shift',
                    severity: AttendanceAlertSeverity::Warning,
                    summary: "Entrada registrada sin guardia/turno programado activo ({$log->staff_role_slug}).",
                    details: [
                        'role' => $log->staff_role_slug,
                        'service_area' => $log->service_area,
                    ],
                );
            }

            return;
        }

        if ($log->event_type === AttendanceEventType::ClockIn && ! $shift->is_on_call && $shift->start_time !== '') {
            $scheduledStart = $this->combineShiftDateTime($shift, $shift->start_time);

            if ($scheduledStart !== null) {
                $lateMinutes = (int) $scheduledStart->diffInMinutes($log->server_occurred_at, false);

                if ($lateMinutes > $policy['lateToleranceMinutes']) {
                    $this->createAlert(
                        log: $log,
                        alertType: 'late_arrival',
                        severity: $lateMinutes > 45 ? AttendanceAlertSeverity::High : AttendanceAlertSeverity::Warning,
                        summary: "Ingreso tardío de {$lateMinutes} min respecto al inicio programado ({$shift->start_time}).",
                        details: [
                            'late_minutes' => $lateMinutes,
                            'tolerance_minutes' => $policy['lateToleranceMinutes'],
                            'shift_code' => $shift->code,
                        ],
                    );
                }
            }
        }

        if (
            $policy['enforceServiceArea']
            && ! $log->is_coverage_shift
            && $log->service_area !== null
            && $shift->service_area !== ''
            && mb_strtolower(trim($log->service_area)) !== mb_strtolower(trim($shift->service_area))
        ) {
            $this->createAlert(
                log: $log,
                alertType: 'area_mismatch',
                severity: AttendanceAlertSeverity::Warning,
                summary: "Área del tótem ({$log->service_area}) difiere del área asignada en guardia ({$shift->service_area}).",
                details: [
                    'totem_area' => $log->service_area,
                    'shift_area' => $shift->service_area,
                    'shift_code' => $shift->code,
                ],
            );
        }
    }

    /**
     * @param  array{
     *     lateToleranceMinutes: int,
     *     maxPauseMinutes: int,
     *     maxShiftHours: int,
     *     enforceScheduledShift: bool,
     *     enforceServiceArea: bool,
     *     allowCoverageOverride: bool
     * }  $policy
     */
    private function checkPauseAndShiftDuration(StaffAttendanceLog $log, array $policy): void
    {
        if ($log->event_type === AttendanceEventType::PauseEnd) {
            $pauseStart = StaffAttendanceLog::query()
                ->where('user_id', $log->user_id)
                ->where('id', '<', $log->id)
                ->where('event_type', AttendanceEventType::PauseStart->value)
                ->orderByDesc('id')
                ->first();

            if ($pauseStart !== null) {
                $pauseMinutes = (int) $pauseStart->server_occurred_at->diffInMinutes($log->server_occurred_at, false);

                if ($pauseMinutes > $policy['maxPauseMinutes']) {
                    $this->createAlert(
                        log: $log,
                        alertType: 'excessive_pause',
                        severity: AttendanceAlertSeverity::Warning,
                        summary: "Pausa laboral extendida ({$pauseMinutes} min; límite de rol {$policy['maxPauseMinutes']} min).",
                        details: [
                            'pause_minutes' => $pauseMinutes,
                            'max_pause_minutes' => $policy['maxPauseMinutes'],
                        ],
                    );
                }
            }
        }

        if ($log->event_type === AttendanceEventType::ClockOut) {
            $clockIn = StaffAttendanceLog::query()
                ->where('user_id', $log->user_id)
                ->where('id', '<', $log->id)
                ->where('event_type', AttendanceEventType::ClockIn->value)
                ->orderByDesc('id')
                ->first();

            if ($clockIn !== null) {
                $shiftMinutes = (int) $clockIn->server_occurred_at->diffInMinutes($log->server_occurred_at, false);
                $maxMinutes = $policy['maxShiftHours'] * 60;

                if ($shiftMinutes > $maxMinutes) {
                    $hours = round($shiftMinutes / 60, 1);
                    $this->createAlert(
                        log: $log,
                        alertType: 'long_shift_duration',
                        severity: AttendanceAlertSeverity::High,
                        summary: "Jornada extendida de {$hours} h superó el máximo de {$policy['maxShiftHours']} h para {$log->staff_role_slug}.",
                        details: [
                            'duration_minutes' => $shiftMinutes,
                            'max_shift_hours' => $policy['maxShiftHours'],
                        ],
                    );
                }
            }
        }
    }

    private function combineShiftDateTime(StaffShift $shift, string $time): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($shift->shift_date->toDateString().' '.$time);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function createAlert(
        StaffAttendanceLog $log,
        string $alertType,
        AttendanceAlertSeverity $severity,
        string $summary,
        array $details,
    ): void {
        StaffAttendanceDiscrepancyAlert::query()->create([
            'attendance_log_id' => $log->id,
            'user_id' => $log->user_id,
            'staff_shift_id' => $log->staff_shift_id,
            'staff_role_slug' => $log->staff_role_slug,
            'service_area' => $log->service_area,
            'alert_type' => $alertType,
            'severity' => $severity->value,
            'status' => AttendanceAlertStatus::Open->value,
            'summary' => $summary,
            'details' => $details,
        ]);
    }
}
