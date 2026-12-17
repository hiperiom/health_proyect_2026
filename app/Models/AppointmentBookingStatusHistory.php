<?php

declare(strict_types=1);

namespace App\Models;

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
 * @property int|null $changed_by_user_id
 * @property string|null $changed_by_role
 * @property string|null $notes
 * @property array<string, mixed>|null $metadata
 * @property Carbon|null $created_at
 * @property-read AppointmentBooking $booking
 * @property-read User|null $changedBy
 */
#[Fillable([
    'appointment_booking_id',
    'from_status',
    'to_status',
    'event_type',
    'changed_by_user_id',
    'changed_by_role',
    'notes',
    'metadata',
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
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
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
