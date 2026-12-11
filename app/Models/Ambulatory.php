<?php

namespace App\Models;

use Database\Factories\AmbulatoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int|null $health_center_id
 * @property string $name
 * @property string|null $description
 * @property string|null $google_maps_url
 * @property string|null $image
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $image_url
 * @property-read HealthCenter|null $healthCenter
 */
#[Fillable(['health_center_id', 'name', 'description', 'google_maps_url', 'image', 'is_active'])]
class Ambulatory extends Model
{
    /** @use HasFactory<AmbulatoryFactory> */
    use HasFactory, SoftDeletes;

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
