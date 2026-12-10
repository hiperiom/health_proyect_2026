<?php

namespace App\Models;

use Database\Factories\HealthCenterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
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
 */
#[Fillable([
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
    use HasFactory, SoftDeletes;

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
