<?php

namespace App\Models;

use Database\Factories\MedicalSpecialtyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property string|null $image
 * @property int|null $parent_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $image_url
 * @property-read MedicalSpecialty|null $parent
 */
#[Fillable(['name', 'description', 'image', 'parent_id', 'is_active'])]
class MedicalSpecialty extends Model
{
    /** @use HasFactory<MedicalSpecialtyFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @return BelongsToMany<Doctor, $this>
     */
    public function doctors(): BelongsToMany
    {
        return $this->belongsToMany(Doctor::class, 'doctor_medical_specialty')
            ->withTimestamps();
    }

    /**
     * Branches (Sucursales) offering this specialty.
     *
     * @return BelongsToMany<Ambulatory, $this>
     */
    public function ambulatories(): BelongsToMany
    {
        return $this->belongsToMany(Ambulatory::class, 'ambulatory_medical_specialty')
            ->withTimestamps();
    }

    /**
     * Health Centers directly associated with this specialty.
     *
     * @return BelongsToMany<HealthCenter, $this>
     */
    public function healthCenters(): BelongsToMany
    {
        return $this->belongsToMany(HealthCenter::class, 'health_center_medical_specialty')
            ->withTimestamps();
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
