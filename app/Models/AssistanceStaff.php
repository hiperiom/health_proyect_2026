<?php

namespace App\Models;

use App\Enums\AssistanceArea;
use App\Enums\AssistancePosition;
use App\Enums\EmploymentType;
use App\Enums\WorkShift;
use Database\Factories\AssistanceStaffFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'user_id',
    'employee_code',
    'position',
    'service_area',
    'shift',
    'employment_type',
    'hire_date',
    'workstation',
    'internal_extension',
    'supervisor_name',
    'has_biosecurity_training',
    'emergency_contact_name',
    'emergency_contact_phone',
    'operational_notes',
    'is_active',
    'created_by_user_id',
])]
class AssistanceStaff extends Model
{
    /** @use HasFactory<AssistanceStaffFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'assistance_staff';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => AssistancePosition::class,
            'service_area' => AssistanceArea::class,
            'shift' => WorkShift::class,
            'employment_type' => EmploymentType::class,
            'hire_date' => 'date',
            'has_biosecurity_training' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
