<?php

namespace App\Models;

use App\Concerns\HasPublicUuid;
use Database\Factories\HealthCenterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $uuid
 * @property string $name
 * @property string $center_type
 * @property string|null $tax_id
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $description
 * @property string|null $google_maps_url
 * @property string|null $image
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $image_url
 * @property-read string $center_type_label
 * @property-read Collection<int, Ambulatory> $branches
 * @property-read Collection<int, MedicalSpecialty> $medicalSpecialties
 * @property-read Collection<int, Doctor> $doctors
 */
#[Fillable([
    'uuid',
    'name',
    'center_type',
    'tax_id',
    'phone',
    'email',
    'description',
    'google_maps_url',
    'image',
    'is_active',
])]
class HealthCenter extends Model
{
    /** @use HasFactory<HealthCenterFactory> */
    use HasFactory, HasPublicUuid, SoftDeletes;

    public const CENTER_TYPES = [
        'hospital' => 'Hospital',
        'clinica' => 'Clínica',
        'policlinica' => 'Policlínica',
        'red_ambulatoria' => 'Red Ambulatoria',
        'centro_diagnostico' => 'Centro Diagnóstico',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Child branches (Sucursales) optionally belonging to this Health Center.
     *
     * @return HasMany<Ambulatory, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Ambulatory::class, 'health_center_id')->orderBy('name');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEffectivelyActive(Builder $query): Builder
    {
        return $query->where('health_centers.is_active', true);
    }

    /**
     * Medical specialties directly associated with this Health Center.
     *
     * @return BelongsToMany<MedicalSpecialty, $this>
     */
    public function medicalSpecialties(): BelongsToMany
    {
        return $this->belongsToMany(MedicalSpecialty::class, 'health_center_medical_specialty')
            ->withTimestamps();
    }

    /**
     * Doctors directly associated with this Health Center.
     *
     * @return BelongsToMany<Doctor, $this>
     */
    public function doctors(): BelongsToMany
    {
        return $this->belongsToMany(Doctor::class, 'health_center_doctor')
            ->withTimestamps();
    }

    /**
     * @return Attribute<string, never>
     */
    protected function centerTypeLabel(): Attribute
    {
        return Attribute::get(fn (): string => self::CENTER_TYPES[$this->center_type] ?? 'Centro de Salud');
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function imageUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->image) {
                return null;
            }

            if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
                return $this->image;
            }

            return Storage::url($this->image);
        });
    }
}
