<?php

namespace App\Models;

use App\Concerns\HasPublicUuid;
use App\Enums\FacilitySpaceType;
use App\Enums\SpaceOperationalStatus;
use Database\Factories\FacilitySpaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $branch_floor_id
 * @property FacilitySpaceType $space_type
 * @property string $code
 * @property string $name
 * @property string|null $wing
 * @property SpaceOperationalStatus $operational_status
 * @property int $capacity
 * @property bool $is_bookable
 * @property array<string, mixed>|null $attributes
 * @property string|null $notes
 * @property bool $is_active
 * @property int|null $legacy_hospital_room_id
 * @property int|null $legacy_consulting_room_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read BranchFloor $floor
 * @property-read HospitalRoom|null $legacyHospitalRoom
 * @property-read ConsultingRoom|null $legacyConsultingRoom
 */
#[Fillable([
    'uuid',
    'branch_floor_id',
    'space_type',
    'code',
    'name',
    'wing',
    'operational_status',
    'capacity',
    'is_bookable',
    'attributes',
    'notes',
    'is_active',
    'legacy_hospital_room_id',
    'legacy_consulting_room_id',
])]
class FacilitySpace extends Model
{
    /** @use HasFactory<FacilitySpaceFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes;

    protected $table = 'facility_spaces';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'branch_floor_id' => 'integer',
            'space_type' => FacilitySpaceType::class,
            'operational_status' => SpaceOperationalStatus::class,
            'capacity' => 'integer',
            'is_bookable' => 'boolean',
            'attributes' => 'array',
            'is_active' => 'boolean',
            'legacy_hospital_room_id' => 'integer',
            'legacy_consulting_room_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<BranchFloor, $this>
     */
    public function floor(): BelongsTo
    {
        return $this->belongsTo(BranchFloor::class, 'branch_floor_id');
    }

    /**
     * @return BelongsTo<HospitalRoom, $this>
     */
    public function legacyHospitalRoom(): BelongsTo
    {
        return $this->belongsTo(HospitalRoom::class, 'legacy_hospital_room_id');
    }

    /**
     * @return BelongsTo<ConsultingRoom, $this>
     */
    public function legacyConsultingRoom(): BelongsTo
    {
        return $this->belongsTo(ConsultingRoom::class, 'legacy_consulting_room_id');
    }

    /**
     * @return HasMany<AppointmentSchedule, $this>
     */
    public function schedules(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class, 'facility_space_id');
    }

    /**
     * @return HasMany<AppointmentSlot, $this>
     */
    public function slots(): HasMany
    {
        return $this->hasMany(AppointmentSlot::class, 'facility_space_id');
    }

    /**
     * Scope to spaces that are active AND whose entire ancestor chain is active.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEffectivelyActive(Builder $query): Builder
    {
        return $query
            ->where('facility_spaces.is_active', true)
            ->whereHas('floor', static function (Builder $floorQuery): void {
                /** @var Builder<BranchFloor> $floorQuery */
                $floorQuery->effectivelyActive();
            });
    }

    /**
     * Scope to spaces eligible for operational assignment (effectively active and available).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOperationalForAssignment(Builder $query): Builder
    {
        return $query
            ->effectivelyActive()
            ->where('facility_spaces.operational_status', SpaceOperationalStatus::Available->value);
    }

    /**
     * Scope to spaces eligible to be scheduled in medical agendas (office, cubicle, laboratory marked bookable).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeBookableForSchedules(Builder $query): Builder
    {
        return $query
            ->effectivelyActive()
            ->where('facility_spaces.is_bookable', true)
            ->whereIn('facility_spaces.space_type', FacilitySpaceType::schedulableValues());
    }
}
