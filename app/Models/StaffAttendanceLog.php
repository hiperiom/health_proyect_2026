<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceEventType;
use App\Enums\AttendanceShiftState;
use App\Exceptions\ImmutableAttendanceLogException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only attendance and access event ledger.
 *
 * @property int $id
 * @property string $event_uuid
 * @property int $user_id
 * @property int|null $device_id
 * @property int|null $challenge_id
 * @property int|null $staff_shift_id
 * @property string $staff_role_slug
 * @property string|null $service_area
 * @property AttendanceEventType $event_type
 * @property AttendanceShiftState $previous_state
 * @property AttendanceShiftState $new_state
 * @property bool $signature_verified
 * @property bool $pin_verified
 * @property bool $is_coverage_shift
 * @property CarbonInterface $server_occurred_at
 * @property CarbonInterface|null $client_reported_at
 * @property string|null $server_ip
 * @property string|null $user_agent
 * @property string|null $totem_code
 * @property int|null $reference_log_id
 * @property string $payload_hash
 * @property string|null $previous_hash
 * @property string|null $notes
 * @property array<string, mixed>|null $metadata
 * @property CarbonInterface $created_at
 * @property-read User $user
 * @property-read StaffAttendanceDevice|null $device
 * @property-read StaffAttendanceChallenge|null $challenge
 * @property-read StaffShift|null $staffShift
 * @property-read self|null $referenceLog
 */
class StaffAttendanceLog extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'staff_attendance_logs';

    protected $fillable = [
        'event_uuid',
        'user_id',
        'device_id',
        'challenge_id',
        'staff_shift_id',
        'staff_role_slug',
        'service_area',
        'event_type',
        'previous_state',
        'new_state',
        'signature_verified',
        'pin_verified',
        'is_coverage_shift',
        'server_occurred_at',
        'client_reported_at',
        'server_ip',
        'user_agent',
        'totem_code',
        'reference_log_id',
        'payload_hash',
        'previous_hash',
        'notes',
        'metadata',
    ];

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw ImmutableAttendanceLogException::modificationForbidden('actualizar');
        });

        static::deleting(function (): never {
            throw ImmutableAttendanceLogException::modificationForbidden('eliminar');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'device_id' => 'integer',
            'challenge_id' => 'integer',
            'staff_shift_id' => 'integer',
            'event_type' => AttendanceEventType::class,
            'previous_state' => AttendanceShiftState::class,
            'new_state' => AttendanceShiftState::class,
            'signature_verified' => 'boolean',
            'pin_verified' => 'boolean',
            'is_coverage_shift' => 'boolean',
            'server_occurred_at' => 'datetime',
            'client_reported_at' => 'datetime',
            'reference_log_id' => 'integer',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<StaffAttendanceDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(StaffAttendanceDevice::class, 'device_id');
    }

    /**
     * @return BelongsTo<StaffAttendanceChallenge, $this>
     */
    public function challenge(): BelongsTo
    {
        return $this->belongsTo(StaffAttendanceChallenge::class, 'challenge_id');
    }

    /**
     * @return BelongsTo<StaffShift, $this>
     */
    public function staffShift(): BelongsTo
    {
        return $this->belongsTo(StaffShift::class, 'staff_shift_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function referenceLog(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reference_log_id');
    }
}
