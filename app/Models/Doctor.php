<?php

namespace App\Models;

use App\Enums\DoctorPrefix;
use App\Enums\Gender;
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
 * @property DoctorPrefix|null $professional_prefix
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
 * @property-read Collection<int, Ambulatory> $ambulatories
 * @property-read Collection<int, DoctorBranchSpecialty> $branchSpecialtyAssignments
 * @property-read Collection<int, DoctorTitle> $titles
 * @property-read Collection<int, HomeCareConversation> $homeCareConversations
 */
#[Fillable([
    'user_id',
    'professional_prefix',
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
            'professional_prefix' => DoctorPrefix::class,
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
     * @return HasMany<AppointmentBooking, $this>
     */
    public function appointmentBookings(): HasMany
    {
        return $this->hasMany(AppointmentBooking::class);
    }

    /**
     * @return HasMany<HomeCareConversation, $this>
     */
    public function homeCareConversations(): HasMany
    {
        return $this->hasMany(HomeCareConversation::class);
    }

    /**
     * @return HasMany<DoctorBranchSpecialty, $this>
     */
    public function branchSpecialtyAssignments(): HasMany
    {
        return $this->hasMany(DoctorBranchSpecialty::class);
    }

    /**
     * Determine whether this doctor is actively assigned to at least one active
     * health center and at least one active branch belonging to those centers.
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

        return $this->ambulatories()
            ->where('ambulatories.is_active', true)
            ->whereIn('ambulatories.health_center_id', $activeCenterIds)
            ->exists();
    }

    /**
     * Determine whether this doctor is assigned to both the given active health center
     * and the given active branch belonging to that center.
     */
    public function isAssignedToFacility(int $healthCenterId, int $ambulatoryId): bool
    {
        $hasCenter = $this->healthCenters()
            ->where('health_centers.id', $healthCenterId)
            ->where('health_centers.is_active', true)
            ->exists();

        if (! $hasCenter) {
            return false;
        }

        return $this->ambulatories()
            ->where('ambulatories.id', $ambulatoryId)
            ->where('ambulatories.health_center_id', $healthCenterId)
            ->where('ambulatories.is_active', true)
            ->exists();
    }

    /**
     * Determine whether this doctor offers the given specialty at the specified branch.
     */
    public function offersSpecialtyAtBranch(int $ambulatoryId, int $specialtyId): bool
    {
        $hasBranch = $this->ambulatories()
            ->where('ambulatories.id', $ambulatoryId)
            ->where('ambulatories.is_active', true)
            ->exists();

        if (! $hasBranch) {
            return false;
        }

        $hasSpecialty = $this->specialties()
            ->where('medical_specialties.id', $specialtyId)
            ->where('medical_specialties.is_active', true)
            ->exists();

        if (! $hasSpecialty) {
            return false;
        }

        $branchAssignmentsExist = $this->branchSpecialtyAssignments()
            ->where('ambulatory_id', $ambulatoryId)
            ->exists();

        if (! $branchAssignmentsExist) {
            return true;
        }

        return $this->branchSpecialtyAssignments()
            ->where('ambulatory_id', $ambulatoryId)
            ->where('medical_specialty_id', $specialtyId)
            ->exists();
    }

    /**
     * Map branch IDs to the list of specialty IDs offered by this doctor at each branch.
     *
     * @return array<int, list<int>>
     */
    public function specialtyIdsByBranch(): array
    {
        $assignments = $this->relationLoaded('branchSpecialtyAssignments')
            ? $this->branchSpecialtyAssignments
            : $this->branchSpecialtyAssignments()->get();

        $masterSpecialtyIds = ($this->relationLoaded('specialties')
            ? $this->specialties
            : $this->specialties()->get(['medical_specialties.id']))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $masterLookup = array_fill_keys($masterSpecialtyIds, true);
        $grouped = [];

        foreach ($assignments as $assignment) {
            $branchId = (int) $assignment->ambulatory_id;
            $specId = (int) $assignment->medical_specialty_id;

            if (! isset($masterLookup[$specId])) {
                continue;
            }

            $grouped[$branchId][] = $specId;
        }

        $branches = $this->relationLoaded('ambulatories')
            ? $this->ambulatories
            : $this->ambulatories()->get(['ambulatories.id']);

        foreach ($branches as $branch) {
            $branchId = (int) $branch->id;

            if (! isset($grouped[$branchId])) {
                $grouped[$branchId] = $masterSpecialtyIds;
            } else {
                $grouped[$branchId] = array_values(array_unique($grouped[$branchId]));
            }
        }

        return $grouped;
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

    public function resolvedPrefix(?UsersProfile $profile = null): string
    {
        if ($this->professional_prefix instanceof DoctorPrefix) {
            return $this->professional_prefix->value;
        }

        if ($profile === null && $this->relationLoaded('user') && $this->user?->relationLoaded('usersProfile')) {
            $profile = $this->user->usersProfile->first();
        }

        return $profile?->gender === Gender::Female
            ? DoctorPrefix::Dra->value
            : DoctorPrefix::Dr->value;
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
