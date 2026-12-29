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
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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

    /**
     * Health centers where this assistance staff member is assigned.
     *
     * @return BelongsToMany<HealthCenter, $this>
     */
    public function healthCenters(): BelongsToMany
    {
        return $this->belongsToMany(HealthCenter::class, 'assistance_staff_health_center')
            ->withTimestamps();
    }

    /**
     * Branches (Sucursales) where this assistance staff member is assigned.
     *
     * @return BelongsToMany<Ambulatory, $this>
     */
    public function ambulatories(): BelongsToMany
    {
        return $this->belongsToMany(Ambulatory::class, 'ambulatory_assistance_staff')
            ->withTimestamps();
    }

    /**
     * Determine whether this staff member has any facility assignments configured.
     */
    public function hasAnyAssignedFacilities(): bool
    {
        return $this->healthCenters()->exists() || $this->ambulatories()->exists();
    }

    /**
     * Determine whether this staff member is assigned to at least one active health center
     * (and, when branches are assigned, at least one active branch belonging to those centers).
     */
    public function hasOperationalFacility(): bool
    {
        $activeCenterIds = $this->healthCenters()
            ->where('health_centers.is_active', true)
            ->pluck('health_centers.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        if ($activeCenterIds === []) {
            return false;
        }

        if (! $this->ambulatories()->exists()) {
            return true;
        }

        return $this->ambulatories()
            ->where('ambulatories.is_active', true)
            ->whereIn('ambulatories.health_center_id', $activeCenterIds)
            ->exists();
    }

    /**
     * Determine whether this staff member is assigned to the given active health center
     * and optional active branch belonging to that center.
     */
    public function isAssignedToFacility(int $healthCenterId, ?int $ambulatoryId = null): bool
    {
        $hasCenter = $this->healthCenters()
            ->where('health_centers.id', $healthCenterId)
            ->where('health_centers.is_active', true)
            ->exists();

        if (! $hasCenter) {
            return false;
        }

        if ($ambulatoryId === null || ! $this->ambulatories()->exists()) {
            return true;
        }

        return $this->ambulatories()
            ->where('ambulatories.id', $ambulatoryId)
            ->where('ambulatories.health_center_id', $healthCenterId)
            ->where('ambulatories.is_active', true)
            ->exists();
    }
}
