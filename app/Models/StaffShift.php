<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class StaffShift extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'staff_shifts';

    protected $fillable = [
        'code',
        'shift_date',
        'shift_type',
        'start_time',
        'end_time',
        'service_area',
        'staff_user_id',
        'staff_name',
        'staff_category',
        'role_label',
        'assigned_beds',
        'status',
        'is_on_call',
        'handover_notes',
        'handed_over_to_shift_id',
        'handover_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shift_date' => 'date',
            'assigned_beds' => 'array',
            'is_on_call' => 'boolean',
            'handover_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function staffUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_user_id');
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function nextShift(): BelongsTo
    {
        return $this->belongsTo(self::class, 'handed_over_to_shift_id');
    }

    /**
     * @return HasMany<NursingCareRecord, $this>
     */
    public function careRecords(): HasMany
    {
        return $this->hasMany(NursingCareRecord::class, 'staff_shift_id');
    }

    /**
     * @return HasMany<NursingAlert, $this>
     */
    public function alerts(): HasMany
    {
        return $this->hasMany(NursingAlert::class, 'staff_shift_id');
    }
}
