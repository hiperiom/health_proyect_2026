<?php

namespace App\Models;

use App\Enums\NursingArea;
use App\Enums\NursingLevel;
use App\Enums\WorkShift;
use Database\Factories\NurseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $license_number
 * @property NursingLevel|null $nursing_level
 * @property NursingArea|null $service_area
 * @property WorkShift|null $shift
 * @property Carbon|null $hire_date
 * @property bool $has_bls_certification
 * @property string|null $emergency_contact_name
 * @property string|null $emergency_contact_phone
 * @property string|null $shift_notes
 * @property bool $is_active
 * @property int|null $created_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read User $user
 * @property-read User|null $createdBy
 */
#[Fillable([
    'user_id',
    'license_number',
    'nursing_level',
    'service_area',
    'shift',
    'hire_date',
    'has_bls_certification',
    'emergency_contact_name',
    'emergency_contact_phone',
    'shift_notes',
    'is_active',
    'created_by_user_id',
])]
class Nurse extends Model
{
    /** @use HasFactory<NurseFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'nursing_level' => NursingLevel::class,
            'service_area' => NursingArea::class,
            'shift' => WorkShift::class,
            'hire_date' => 'date',
            'has_bls_certification' => 'boolean',
            'is_active' => 'boolean',
            'created_by_user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Health centers where this nurse is assigned.
     *
     * @return BelongsToMany<HealthCenter, $this>
     */
    public function healthCenters(): BelongsToMany
    {
        return $this->belongsToMany(HealthCenter::class, 'health_center_nurse')
            ->withTimestamps();
    }

    /**
     * Branches (Sucursales) where this nurse is assigned.
     *
     * @return BelongsToMany<Ambulatory, $this>
     */
    public function ambulatories(): BelongsToMany
    {
        return $this->belongsToMany(Ambulatory::class, 'ambulatory_nurse')
            ->withTimestamps();
    }

    /**
     * Determine whether this nurse has any facility assignments configured.
     */
    public function hasAnyAssignedFacilities(): bool
    {
        return $this->healthCenters()->exists() || $this->ambulatories()->exists();
    }

    /**
     * Determine whether this nurse is assigned to at least one active health center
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
     * Determine whether this nurse is assigned to the given active health center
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
