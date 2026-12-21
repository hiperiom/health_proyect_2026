<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ImmutableAppointmentAuditException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $appointment_booking_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string $event_type
 * @property string $action_category
 * @property string|null $source
 * @property int|null $changed_by_user_id
 * @property string|null $changed_by_role
 * @property string|null $notes
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property Carbon|null $created_at
 * @property-read AppointmentBooking $booking
 * @property-read User|null $changedBy
 */
#[Fillable([
    'appointment_booking_id',
    'from_status',
    'to_status',
    'event_type',
    'action_category',
    'source',
    'changed_by_user_id',
    'changed_by_role',
    'notes',
    'old_values',
    'new_values',
    'metadata',
    'ip_address',
    'user_agent',
    'created_at',
])]
class AppointmentBookingStatusHistory extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'appointment_booking_status_histories';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'appointment_booking_id' => 'integer',
            'changed_by_user_id' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw ImmutableAppointmentAuditException::modificationForbidden('actualizar');
        });

        static::deleting(function (): never {
            throw ImmutableAppointmentAuditException::modificationForbidden('eliminar');
        });
    }

    /**
     * @return BelongsTo<AppointmentBooking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(AppointmentBooking::class, 'appointment_booking_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
