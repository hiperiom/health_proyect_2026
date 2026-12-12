<?php

namespace App\Models;

use Database\Factories\DoctorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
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
 * @property int $user_id
 * @property string|null $license_number
 * @property Carbon|null $hire_date
 * @property string|null $bio
 * @property float $rating_average
 * @property int $rating_count
 * @property string|null $signature_path
 * @property string|null $stamp_path
 * @property bool $is_active
 * @property int|null $created_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string|null $signature_url
 * @property-read string|null $stamp_url
 * @property-read User $user
 * @property-read User|null $createdBy
 * @property-read Collection<int, MedicalSpecialty> $specialties
 * @property-read Collection<int, HealthCenter> $healthCenters
 * @property-read Collection<int, DoctorTitle> $titles
 * @property-read Collection<int, HomeCareConversation> $homeCareConversations
 */
#[Fillable([
    'user_id',
    'license_number',
    'hire_date',
    'bio',
    'rating_average',
    'rating_count',
    'signature_path',
    'stamp_path',
    'is_active',
    'created_by_user_id',
])]
class Doctor extends Model
{
    /** @use HasFactory<DoctorFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'hire_date' => 'date',
            'rating_average' => 'float',
            'rating_count' => 'integer',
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
     * @return BelongsToMany<MedicalSpecialty, $this>
     */
    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(MedicalSpecialty::class, 'doctor_medical_specialty')
            ->withTimestamps();
    }

    /**
     * Branches (Sucursales) where this doctor practices.
     *
     * @return BelongsToMany<Ambulatory, $this>
     */
    public function ambulatories(): BelongsToMany
    {
        return $this->belongsToMany(Ambulatory::class, 'ambulatory_doctor')
            ->withTimestamps();
    }

    /**
     * Health Centers where this doctor practices.
     *
     * @return BelongsToMany<HealthCenter, $this>
     */
    public function healthCenters(): BelongsToMany
    {
        return $this->belongsToMany(HealthCenter::class, 'health_center_doctor')
            ->withTimestamps();
    }

    /**
     * @return HasMany<AppointmentSchedule, $this>
     */
    public function appointmentSchedules(): HasMany
    {
        return $this->hasMany(AppointmentSchedule::class);
    }

    /**
     * @return HasMany<HomeCareConversation, $this>
     */
    public function homeCareConversations(): HasMany
    {
        return $this->hasMany(HomeCareConversation::class);
    }

    /**
     * @return HasMany<DoctorTitle, $this>
     */
    public function titles(): HasMany
    {
        return $this->hasMany(DoctorTitle::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function signatureUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->signature_path) {
                return null;
            }

            return Storage::url($this->signature_path);
        });
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function stampUrl(): Attribute
    {
        return Attribute::get(function (): ?string {
            if (! $this->stamp_path) {
                return null;
            }

            return Storage::url($this->stamp_path);
        });
    }
}
