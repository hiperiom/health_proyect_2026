<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceAlertSeverity;
use App\Enums\AttendanceAlertStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $attendance_log_id
 * @property int $user_id
 * @property int|null $staff_shift_id
 * @property string $staff_role_slug
 * @property string|null $service_area
 * @property string $alert_type
 * @property AttendanceAlertSeverity $severity
 * @property AttendanceAlertStatus $status
 * @property string $summary
 * @property array<string, mixed>|null $details
 * @property int|null $reviewed_by_user_id
 * @property CarbonInterface|null $reviewed_at
 * @property string|null $review_notes
 * @property-read StaffAttendanceLog $attendanceLog
 * @property-read User $user
 * @property-read StaffShift|null $staffShift
 * @property-read User|null $reviewedBy
 */
class StaffAttendanceDiscrepancyAlert extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'staff_attendance_discrepancy_alerts';

    protected $fillable = [
        'attendance_log_id',
        'user_id',
        'staff_shift_id',
        'staff_role_slug',
        'service_area',
        'alert_type',
        'severity',
        'status',
        'summary',
        'details',
        'reviewed_by_user_id',
        'reviewed_at',
        'review_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attendance_log_id' => 'integer',
            'user_id' => 'integer',
            'staff_shift_id' => 'integer',
            'severity' => AttendanceAlertSeverity::class,
            'status' => AttendanceAlertStatus::class,
            'details' => 'array',
            'reviewed_by_user_id' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StaffAttendanceLog, $this>
     */
    public function attendanceLog(): BelongsTo
    {
        return $this->belongsTo(StaffAttendanceLog::class, 'attendance_log_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<StaffShift, $this>
     */
    public function staffShift(): BelongsTo
    {
        return $this->belongsTo(StaffShift::class, 'staff_shift_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
