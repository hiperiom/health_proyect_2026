<?php

namespace App\Models;

use App\Concerns\HasPublicUuid;
use Database\Factories\BranchFloorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $uuid
 * @property int $ambulatory_id
 * @property string $code
 * @property string $name
 * @property int $floor_order
 * @property bool $is_ground_floor
 * @property string|null $description
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Ambulatory $branch
 * @property-read Collection<int, FacilitySpace> $spaces
 */
#[Fillable([
    'uuid',
    'ambulatory_id',
    'code',
    'name',
    'floor_order',
    'is_ground_floor',
    'description',
    'is_active',
])]
class BranchFloor extends Model
{
    /** @use HasFactory<BranchFloorFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes;

    protected $table = 'branch_floors';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ambulatory_id' => 'integer',
            'floor_order' => 'integer',
            'is_ground_floor' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Ambulatory, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class, 'ambulatory_id');
    }

    /**
     * @return HasMany<FacilitySpace, $this>
     */
    public function spaces(): HasMany
    {
        return $this->hasMany(FacilitySpace::class, 'branch_floor_id')->orderBy('code')->orderBy('id');
    }

    /**
     * Scope to floors that are active AND whose parent branch (and health center, if any) are active.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEffectivelyActive(Builder $query): Builder
    {
        return $query
            ->where('branch_floors.is_active', true)
            ->whereHas('branch', static function (Builder $branchQuery): void {
                /** @var Builder<Ambulatory> $branchQuery */
                $branchQuery->effectivelyActive();
            });
    }
}
