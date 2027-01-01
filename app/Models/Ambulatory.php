<?php

namespace App\Models;

use App\Concerns\HasPublicUuid;
use Database\Factories\AmbulatoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $uuid
 * @property int|null $health_center_id
 * @property string $name
 * @property string|null $code
 * @property string|null $description
 * @property string|null $google_maps_url
 * @property string|null $opening_time
 * @property string|null $closing_time
 * @property string|null $image
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $image_url
 * @property-read HealthCenter|null $healthCenter
 * @property-read Collection<int, BranchFloor> $floors
 * @property-read Collection<int, FacilitySpace> $spaces
 */
#[Fillable(['uuid', 'health_center_id', 'name', 'code', 'description', 'google_maps_url', 'opening_time', 'closing_time', 'image', 'is_active'])]
class Ambulatory extends Model
{
    /** @use HasFactory<AmbulatoryFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'health_center_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Optional parent Health Center (Centro de Salud).
     *
     * @return BelongsTo<HealthCenter, $this>
     */
    public function healthCenter(): BelongsTo
    {
        return $this->belongsTo(HealthCenter::class, 'health_center_id');
    }

    /**
     * Floors (Pisos) belonging to this branch, ordered by floor_order.
     *
     * @return HasMany<BranchFloor, $this>
     */
    public function floors(): HasMany
    {
        return $this->hasMany(BranchFloor::class, 'ambulatory_id')
            ->orderBy('floor_order')
            ->orderBy('id');
    }

    /**
     * Operational spaces across all floors of this branch.
     *
     * @return HasManyThrough<FacilitySpace, BranchFloor, $this>
     */
    public function spaces(): HasManyThrough
    {
        return $this->hasManyThrough(
            FacilitySpace::class,
            BranchFloor::class,
            'ambulatory_id',
            'branch_floor_id',
        );
    }

    /**
     * Scope to branches that are active and whose parent Health Center (if linked) is also active.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEffectivelyActive(Builder $query): Builder
    {
        return $query
            ->where('ambulatories.is_active', true)
            ->where(static function (Builder $inner): void {
                $inner->whereNull('ambulatories.health_center_id')
                    ->orWhereHas('healthCenter', static function (Builder $centerQuery): void {
                        $centerQuery->effectivelyActive();
                    });
            });
    }

    /**
     * Specialties offered by this branch (Sucursal).
     *
     * @return BelongsToMany<MedicalSpecialty, $this>
     */
    public function medicalSpecialties(): BelongsToMany
    {
        return $this->belongsToMany(MedicalSpecialty::class, 'ambulatory_medical_specialty')
            ->withTimestamps();
    }

    /**
     * Doctors assigned to this branch (Sucursal).
     *
     * @return BelongsToMany<Doctor, $this>
     */
    public function doctors(): BelongsToMany
    {
        return $this->belongsToMany(Doctor::class, 'ambulatory_doctor')
            ->withTimestamps();
    }

    public function formattedOpeningTime(): ?string
    {
        return $this->formatOperatingTime($this->opening_time);
    }

    public function formattedClosingTime(): ?string
    {
        return $this->formatOperatingTime($this->closing_time);
    }

    public function operatingHoursLabel(): ?string
    {
        $open = $this->formattedOpeningTime();
        $close = $this->formattedClosingTime();

        if ($open === null || $close === null) {
            return null;
        }

        return "{$open} – {$close}";
    }

    protected function formatOperatingTime(?string $rawTime): ?string
    {
        if ($rawTime === null) {
            return null;
        }

        $trimmed = trim($rawTime);

        if ($trimmed === '') {
            return null;
        }

        try {
            return Carbon::parse($trimmed)->format('h:i A');
        } catch (\Throwable) {
            return $trimmed;
        }
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->image) {
                return null;
            }

            if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://') || str_starts_with($this->image, '/')) {
                return $this->image;
            }

            return Storage::url($this->image);
        });
    }
}
