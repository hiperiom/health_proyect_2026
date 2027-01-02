<?php

namespace App\Models;

use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property ?string $email
 * @property Carbon|null $email_verified_at
 * @property UserStatus|null $status
 * @property bool $is_dependent_account
 * @property bool $requires_profile_completion
 * @property Carbon|null $booking_penalty_until
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $active_role_id
 * @property int|null $active_health_center_id
 * @property int|null $active_ambulatory_id
 * @property array<string, mixed>|null $theme_settings
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Role> $roles
 * @property-read Collection<int, Permission> $permissions
 * @property-read Collection<int, PatientRelative> $patientRelatives
 * @property-read Role|null $activeRole
 * @property-read HealthCenter|null $activeHealthCenter
 * @property-read Ambulatory|null $activeAmbulatory
 */
#[Fillable(['name', 'email', 'status', 'is_dependent_account', 'booking_penalty_until', 'password', 'password_updated', 'requires_profile_completion', 'active_role_id', 'active_health_center_id', 'active_ambulatory_id', 'theme_settings'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'password_updated' => 'boolean',
            'requires_profile_completion' => 'boolean',
            'is_dependent_account' => 'boolean',
            'booking_penalty_until' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'status' => UserStatus::class,
            'active_health_center_id' => 'integer',
            'active_ambulatory_id' => 'integer',
            'theme_settings' => 'array',
        ];
    }

    /**
     * Active Health Center selected for the current session.
     *
     * @return BelongsTo<HealthCenter, $this>
     */
    public function activeHealthCenter(): BelongsTo
    {
        return $this->belongsTo(HealthCenter::class, 'active_health_center_id');
    }

    /**
     * Active Branch (Sucursal) selected for the current session, if any.
     *
     * @return BelongsTo<Ambulatory, $this>
     */
    public function activeAmbulatory(): BelongsTo
    {
        return $this->belongsTo(Ambulatory::class, 'active_ambulatory_id');
    }

    /**
     * Get the active role assigned to the user.
     *
     * @return BelongsToMany<Role>
     */
    public function activeRole(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'users_roles')
            ->wherePivot('role_id', $this->active_role_id)
            ->withTimestamps();
    }

    /**
     * Get the roles assigned to the user.
     *
     * @return BelongsToMany<Role>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'users_roles')
            ->withTimestamps();
    }

    /**
     * The permissions assigned directly to the user.
     *
     * @return BelongsToMany<Permission>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'users_permissions')
            ->withTimestamps();
    }

    /**
     * User profiles created by this user (i.e. profile records associated
     * with the user account through `created_by_user_id`).
     *
     * @return HasMany<UsersProfile>
     */
    public function createdUsersProfiles(): HasMany
    {
        return $this->hasMany(UsersProfile::class, 'created_by_user_id');
    }

    /**
     * The user profile record linked to this user account through `user_id`.
     *
     * @return HasMany<UsersProfile>
     */
    public function usersProfile(): HasMany
    {
        return $this->hasMany(UsersProfile::class, 'user_id');
    }

    /**
     * Clinical PDF documents belonging to this patient user.
     *
     * @return HasMany<PatientDocument, $this>
     */
    public function patientDocuments(): HasMany
    {
        return $this->hasMany(PatientDocument::class, 'patient_user_id');
    }

    /**
     * Family relatives registered under this patient user.
     *
     * @return HasMany<PatientRelative, $this>
     */
    public function patientRelatives(): HasMany
    {
        return $this->hasMany(PatientRelative::class, 'user_id');
    }

    /**
     * Registered PWA Web Push subscriptions for this user.
     *
     * @return HasMany<PushSubscription, $this>
     */
    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    /**
     * The doctor profile linked to this user account, if any.
     *
     * @return HasOne<Doctor, $this>
     */
    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    /**
     * The nurse profile linked to this user account, if any.
     *
     * @return HasOne<Nurse, $this>
     */
    public function nurse(): HasOne
    {
        return $this->hasOne(Nurse::class);
    }

    /**
     * The assistance staff profile linked to this user account, if any.
     *
     * @return HasOne<AssistanceStaff, $this>
     */
    public function assistanceStaff(): HasOne
    {
        return $this->hasOne(AssistanceStaff::class);
    }

    /**
     * Determine whether this user holds the superusuario role.
     */
    public function hasSuperuserRole(): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('slug', Role::SUPERUSER_SLUG);
        }

        return $this->roles()->where('slug', Role::SUPERUSER_SLUG)->exists();
    }

    /**
     * Return all roles this user is allowed to enter or switch into.
     *
     * Superusers can choose any role registered in the system; regular
     * users can only choose among their directly assigned roles.
     *
     * @return Collection<int, Role>
     */
    public function selectableRoles(): Collection
    {
        if ($this->hasSuperuserRole()) {
            return Role::query()
                ->orderBy('id')
                ->get(['id', 'name', 'slug', 'color_class', 'text_class', 'icon_svg']);
        }

        return $this->roles()
            ->orderBy('roles.id')
            ->get(['roles.id', 'roles.name', 'roles.slug', 'roles.color_class', 'roles.text_class', 'roles.icon_svg']);
    }

    /**
     * Determine whether this user is authorized to activate the given role.
     */
    public function canActAsRole(int $roleId): bool
    {
        if ($this->hasSuperuserRole()) {
            return Role::query()->whereKey($roleId)->exists();
        }

        return $this->roles()->where('roles.id', $roleId)->exists();
    }

    /**
     * Determine whether this user should be prompted to pick a role on login.
     */
    public function requiresRoleSelection(): bool
    {
        return $this->selectableRoles()->count() > 1;
    }

    /**
     * Get the user's active role.
     */
    public function getActiveRoleAttribute(): ?Role
    {
        if ($this->active_role_id !== null) {
            $assigned = $this->roles->firstWhere('id', $this->active_role_id);

            if ($assigned !== null) {
                return $assigned;
            }

            if ($this->hasSuperuserRole()) {
                return Role::query()->find($this->active_role_id);
            }
        }

        return $this->primaryRole();
    }

    /**
     * Get the user's primary role (the only role, if any).
     */
    public function primaryRole(): ?Role
    {
        return $this->roles()->first();
    }

    /**
     * Get the user's list of permission slugs available right now.
     *
     * The list is derived from the role the user is currently active
     * in (or the primary role when no active role is set). The
     * superusuario short-circuits to every permission in the system
     * so the role can manage everything.
     *
     * - Active as superusuario -> every permission in the system.
     * - Active as anything else -> the union of:
     *     1) the user's directly assigned permissions (`users_permissions`)
     *     2) permissions enabled for the active role via the
     *        `roles_modules_permissions` pivot.
     *
     * @return array<int, string>
     */
    public function permissionSlugs(): array
    {
        $activeRole = $this->activeRole ?? $this->primaryRole();

        if ($activeRole?->slug === Role::SUPERUSER_SLUG) {
            return Permission::query()->pluck('slug')->all();
        }

        $directSlugs = $this->permissions()->pluck('slug')->all();

        $rolePermissionSlugs = [];
        if ($activeRole !== null) {
            $rolePermissionSlugs = DB::table('roles_modules_permissions as rmp')
                ->join('permissions as p', 'p.id', '=', 'rmp.permission_id')
                ->where('rmp.role_id', $activeRole->id)
                ->pluck('p.slug')
                ->all();
        }

        $combined = array_values(array_unique(array_merge($directSlugs, $rolePermissionSlugs)));

        // Hard rule: system governance permissions (`roles.*`, `permissions.*`,
        // `modules.*`) are strictly reserved to an active superusuario.
        $combined = array_values(array_filter(
            $combined,
            static fn (string $slug): bool => ! str_starts_with($slug, 'roles.')
                && ! str_starts_with($slug, 'permissions.')
                && ! str_starts_with($slug, 'modules.'),
        ));

        if ($activeRole?->slug === 'doctor') {
            $combined = array_values(array_filter(
                $combined,
                static fn (string $slug): bool => ! str_starts_with($slug, 'staff-attendance.'),
            ));
        }

        sort($combined);

        return $combined;
    }

    /**
     * Determine whether the user has a matching record in any of the
     * domain tables that justify the given role.
     *
     * For the `paciente` role, the user is considered to "own" a user
     * profile record if they are linked through `users_profiles.user_id`.
     *
     * For staff roles (`doctor`, `enfermeria`, `asistencial`) we currently
     * do not have dedicated domain tables, so we fall back to the same
     * `createdUsersProfiles` association as a proxy: a staff user that has
     * created user profile records is allowed to keep their role. This can
     * be tightened later by introducing proper staff tables.
     *
     * For administrative roles (`superusuario`, `administrador`) the user
     * is always considered to have a valid match because those roles
     * describe an organisational position rather than a domain record.
     */
    public function hasDomainRecordForRole(string $roleSlug): bool
    {
        return match ($roleSlug) {
            'paciente' => $this->usersProfile()->exists(),
            'doctor' => $this->doctor()->exists() || $this->createdUsersProfiles()->exists(),
            'enfermeria' => $this->nurse()->exists() || $this->createdUsersProfiles()->exists(),
            'asistencial' => $this->assistanceStaff()->exists() || $this->createdUsersProfiles()->exists(),
            'superusuario', 'administrador' => true,
            default => false,
        };
    }

    /**
     * Return only the roles that the user is currently entitled to keep
     * because they have a matching domain record. Roles for which the
     * user has no domain record are dropped, so callers can render an
     * "Indefinido" placeholder for users without any entitled role.
     *
     * @return Collection<int, Role>
     */
    public function entitledRoles(): Collection
    {
        return $this->roles
            ->filter(fn (Role $role): bool => $this->hasDomainRecordForRole($role->slug))
            ->values();
    }

    /**
     * Determine whether the user has a complete patient profile record.
     */
    public function hasCompletePatientProfile(): bool
    {
        $profile = $this->relationLoaded('usersProfile')
            ? $this->usersProfile->first()
            : $this->usersProfile()->first();

        if ($profile === null) {
            return false;
        }

        $requiredAttributes = [
            $profile->first_name,
            $profile->last_name,
            $profile->nacionality?->value,
            $profile->dni,
            $profile->birth_date,
            $profile->gender?->value,
            $profile->phone_mobile,
        ];

        foreach ($requiredAttributes as $value) {
            if ($value === null || $value === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Determine whether the user must complete their patient profile before
     * entering the patient dashboard.
     */
    public function needsPatientProfileCompletion(): bool
    {
        return $this->requires_profile_completion && ! $this->hasCompletePatientProfile();
    }
}
