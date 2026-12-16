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
 * @property int $user_id
 * @property int $issued_by_user_id
 * @property string $token_hash
 * @property string $otp_hash
 * @property string $staff_role_slug
 * @property string|null $service_area
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $consumed_at
 * @property CarbonInterface|null $revoked_at
 * @property int $attempts
 * @property int $max_attempts
 * @property-read User $user
 * @property-read User $issuedBy
 */
class StaffAttendanceEnrollmentToken extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'staff_attendance_enrollment_tokens';

    protected $fillable = [
        'user_id',
        'issued_by_user_id',
        'token_hash',
        'otp_hash',
        'staff_role_slug',
        'service_area',
        'expires_at',
        'consumed_at',
        'revoked_at',
        'attempts',
        'max_attempts',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token_hash',
        'otp_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'issued_by_user_id' => 'integer',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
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
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }
}
