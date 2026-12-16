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
 * @property string $challenge_uuid
 * @property string $nonce
 * @property string $totem_code
 * @property string $service_area
 * @property int|null $health_center_id
 * @property int|null $ambulatory_id
 * @property int|null $issued_by_user_id
 * @property CarbonInterface $issued_at
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $consumed_at
 * @property int|null $consumed_by_device_id
 * @property string|null $issued_ip
 * @property-read HealthCenter|null $healthCenter
 * @property-read Ambulatory|null $ambulatory
 * @property-read User|null $issuedBy
 * @property-read StaffAttendanceDevice|null $consumedByDevice
 */
class StaffAttendanceChallenge extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    protected $table = 'staff_attendance_challenges';

    protected $fillable = [
        'challenge_uuid',
        'nonce',
        'totem_code',
        'service_area',
        'health_center_id',
        'ambulatory_id',
        'issued_by_user_id',
        'issued_at',
        'expires_at',
        'consumed_at',
        'consumed_by_device_id',
        'issued_ip',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'health_center_id' => 'integer',
            'ambulatory_id' => 'integer',
            'issued_by_user_id' => 'integer',
            'issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
            'consumed_by_device_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<HealthCenter, $this>
     */
    public function healthCenter(): BelongsTo
    {
        return $this->belongsTo(HealthCenter::class, 'health_center_id');
    }

    /**
     * @return BelongsTo<Ambulatory, $this>
     */
    public function ambulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class, 'ambulatory_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_user_id');
    }

    /**
     * @return BelongsTo<StaffAttendanceDevice, $this>
     */
    public function consumedByDevice(): BelongsTo
    {
        return $this->belongsTo(StaffAttendanceDevice::class, 'consumed_by_device_id');
    }
}
