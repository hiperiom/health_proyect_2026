<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $device_uuid
 * @property int $user_id
 * @property string $device_label
 * @property string $public_key_pem
 * @property string $public_key_fingerprint
 * @property string $key_algorithm
 * @property string $staff_role_slug
 * @property string|null $service_area
 * @property string $pin_hash
 * @property int $pin_failed_attempts
 * @property CarbonInterface|null $pin_locked_until
 * @property string $status
 * @property CarbonInterface $enrolled_at
 * @property CarbonInterface|null $last_used_at
 * @property string|null $last_seen_ip
 * @property CarbonInterface|null $revoked_at
 * @property int|null $revoked_by_user_id
 * @property string|null $revocation_reason
 * @property-read User $user
 * @property-read User|null $revokedBy
 */
class StaffAttendanceDevice extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'staff_attendance_devices';

    protected $fillable = [
        'device_uuid',
        'user_id',
        'device_label',
        'public_key_pem',
        'public_key_fingerprint',
        'key_algorithm',
        'staff_role_slug',
        'service_area',
        'pin_hash',
        'pin_failed_attempts',
        'pin_locked_until',
        'status',
        'enrolled_at',
        'last_used_at',
        'last_seen_ip',
        'revoked_at',
        'revoked_by_user_id',
        'revocation_reason',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'pin_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'pin_failed_attempts' => 'integer',
            'pin_locked_until' => 'datetime',
            'enrolled_at' => 'datetime',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
            'revoked_by_user_id' => 'integer',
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
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }
}
