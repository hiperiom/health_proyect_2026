<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NursingAlert extends Model
{
    use HasFactory;

    protected $table = 'nursing_alerts';

    protected $fillable = [
        'staff_shift_id',
        'nursing_care_record_id',
        'bed_or_scope',
        'title',
        'severity',
        'action_label',
        'action_type',
        'status',
        'resolution_note',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StaffShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(StaffShift::class, 'staff_shift_id');
    }

    /**
     * @return BelongsTo<NursingCareRecord, $this>
     */
    public function careRecord(): BelongsTo
    {
        return $this->belongsTo(NursingCareRecord::class, 'nursing_care_record_id');
    }
}
