<?php

namespace App\Services\Users;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\UserServiceInterface;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\AccountPasswordSetupNotification;
use App\Support\AvatarCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UserService implements UserServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function indexData(array $filters): array
    {
        return [
            ...$this->paginatedUsers($filters),
            'availableRoles' => $this->availableRoles(),
            'allPermissions' => $this->allPermissions(),
            'availableStatuses' => $this->availableStatuses(),
            'availableNacionalities' => $this->availableNacionalities(),
            'availableGenders' => $this->availableGenders(),
            'availableStates' => $this->geoCache->allStates(),
            'availableMunicipalities' => $this->geoCache->allMunicipalities(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function editData(User $user, array $filters): array
    {
        $user->load(['roles:id,slug,name', 'permissions:id', 'usersProfile']);
        $profile = $user->usersProfile->first();

        return [
            ...$this->paginatedUsers($filters),
            'item' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status?->value,
                'role_ids' => $user->roles->pluck('id')->values()->all(),
                'permission_ids' => $user->permissions->pluck('id')->values()->all(),
                'usersProfileId' => $profile?->id,
                'photoUrl' => $profile?->photo_url,
                'firstName' => $profile?->first_name,
                'lastName' => $profile?->last_name,
                'nacionality' => $profile?->nacionality?->value,
                'dni' => $profile?->dni,
                'birthDate' => $profile?->birth_date?->toDateString(),
                'gender' => $profile?->gender?->value,
                'phoneMobile' => $profile?->phone_mobile,
                'phoneLandline' => $profile?->phone_landline,
                'stateId' => $profile?->state_id,
                'municipalityId' => $profile?->municipality_id,
                'address' => $profile?->address,
            ],
            'availableRoles' => $this->availableRoles(),
            'allPermissions' => $this->allPermissions(),
            'availableStatuses' => $this->availableStatuses(),
            'availableNacionalities' => $this->availableNacionalities(),
            'availableGenders' => $this->availableGenders(),
            'availableStates' => $this->geoCache->allStates(),
            'availableMunicipalities' => $this->geoCache->allMunicipalities(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{user: User, passwordSetupSent: bool}
     */
    public function store(array $data, ?int $actorId): array
    {
        $internalPassword = Str::password(24);
        $data = $this->normalizeOptionalFields($data);

        $user = DB::transaction(function () use ($data, $internalPassword, $actorId): User {
            $user = User::create([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'email' => $data['email'],
                'status' => $data['status'],
                'password' => $internalPassword,
                'password_updated' => false,
            ]);

            $role = Role::query()->firstOrCreate(
                ['slug' => 'paciente'],
                ['name' => 'Paciente']
            );
            $user->roles()->sync([$role->id]);

            UsersProfile::create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'nacionality' => $data['nacionality'],
                'dni' => $data['dni'],
                'birth_date' => $data['birth_date'],
                'gender' => $data['gender'],
                'phone_mobile' => $data['phone_mobile'],
                'phone_landline' => $data['phone_landline'] ?? null,
                'state_id' => $data['state_id'] ?? null,
                'municipality_id' => $data['municipality_id'] ?? null,
                'address' => $data['address'] ?? null,
                'user_id' => $user->id,
                'created_by_user_id' => $actorId,
            ]);

            if (filled($user->email)) {
                DB::afterCommit(static function () use ($user): void {
                    $token = Password::broker()->createToken($user);
                    $user->notify(new AccountPasswordSetupNotification($token, (string) $user->email));
                });
            }

            return $user;
        });

        return [
            'user' => $user,
            'passwordSetupSent' => filled($user->email),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{error: string|null}
     */
    public function update(User $target, array $data, ?User $actor): array
    {
        if ($this->isSuperuser($target) && ! $this->actingUserActiveAsSuperuser($actor)) {
            return ['error' => __('No puedes modificar la cuenta de un superusuario.')];
        }

        $roleIds = $data['role_ids'] ?? null;
        unset($data['role_ids']);

        if ($roleIds !== null) {
            $roleIds = $this->normalizeRoleIds($roleIds);
            $roleGuardError = $this->roleAssignmentGuardError($target, $roleIds, $actor);

            if ($roleGuardError !== null) {
                return ['error' => $roleGuardError];
            }
        }

        $statusGuardError = $this->statusChangeGuardError($target, $data['status'] ?? null, $actor);
        if ($statusGuardError !== null) {
            return ['error' => $statusGuardError];
        }

        $data = $this->normalizeOptionalFields($data);

        DB::transaction(function () use ($target, $data, $roleIds, $actor): void {
            $email = $data['email'] ?? null;
            $firstName = $data['first_name'] ?? null;
            $lastName = $data['last_name'] ?? null;

            $userFields = [];
            if ($email !== null) {
                $userFields['email'] = $email;
            }
            if (array_key_exists('status', $data)) {
                $userFields['status'] = $data['status'];
            }
            if ($firstName !== null || $lastName !== null) {
                $profile = $target->usersProfile->first();
                $userFields['name'] = trim(
                    ($firstName ?? $profile?->first_name ?? '').' '.($lastName ?? $profile?->last_name ?? '')
                );
            }

            if ($userFields !== []) {
                $target->update($userFields);
            }

            $profileFields = collect($data)->only([
                'first_name',
                'last_name',
                'nacionality',
                'dni',
                'birth_date',
                'gender',
                'phone_mobile',
                'phone_landline',
                'state_id',
                'municipality_id',
                'address',
            ])->filter(fn ($value, $key) => $value !== null || in_array($key, ['phone_landline', 'state_id', 'municipality_id', 'address'], true))->all();

            $profile = $target->usersProfile->first();

            if ($profileFields !== []) {
                if ($profile === null) {
                    UsersProfile::create(array_merge($profileFields, [
                        'user_id' => $target->id,
                        'created_by_user_id' => $actor?->id,
                    ]));
                } else {
                    $profile->update($profileFields);
                }
            }

            if ($roleIds !== null) {
                $target->roles()->sync($roleIds);
            }
        });

        return ['error' => null];
    }

    public function emailExists(string $email, ?int $ignoreUserId = null): bool
    {
        return User::query()
            ->when($ignoreUserId !== null, fn ($query) => $query->where('id', '!=', $ignoreUserId))
            ->where('email', trim($email))
            ->exists();
    }

    public function dniExists(string $dni, ?int $ignoreUserId = null): bool
    {
        return UsersProfile::query()
            ->when($ignoreUserId !== null, fn ($query) => $query->where('user_id', '!=', $ignoreUserId))
            ->where('dni', trim($dni))
            ->exists();
    }

    /**
     * @return array{error: string|null, photoUrl: string|null}
     */
    public function storePhoto(User $user, UploadedFile $photo, ?User $actor = null): array
    {
        if ($this->isSuperuser($user) && ! $this->actingUserActiveAsSuperuser($actor)) {
            return [
                'error' => __('No puedes modificar la fotografía de un superusuario.'),
                'photoUrl' => null,
            ];
        }

        $profile = $user->usersProfile->first();

        if ($profile === null) {
            return [
                'error' => __('Primero debe completar y guardar los datos del perfil del usuario antes de subir una fotografía.'),
                'photoUrl' => null,
            ];
        }

        $this->deletePhotoFile($profile);

        $extension = $photo->getClientOriginalExtension();
        $filename = sprintf('%s-%s.%s', $profile->id, (string) Str::ulid(), strtolower($extension));
        $path = $photo->storeAs(
            "users-profiles/photos/{$profile->id}",
            $filename,
            'public',
        );

        $profile->update(['photo_path' => $path]);

        return [
            'error' => null,
            'photoUrl' => $profile->fresh()?->photo_url,
        ];
    }

    /**
     * @return array{error: string|null}
     */
    public function destroyPhoto(User $user, ?User $actor = null): array
    {
        if ($this->isSuperuser($user) && ! $this->actingUserActiveAsSuperuser($actor)) {
            return ['error' => __('No puedes eliminar la fotografía de un superusuario.')];
        }

        $profile = $user->usersProfile->first();

        if ($profile === null) {
            return ['error' => __('El usuario no tiene un perfil asociado.')];
        }

        $this->deletePhotoFile($profile);
        $profile->update(['photo_path' => null]);

        return ['error' => null];
    }

    /**
     * @return array{error: string|null}
     */
    public function resetPassword(User $target, ?User $actor): array
    {
        if ($actor !== null && $target->id === $actor->id) {
            return ['error' => __('No puedes restablecer tu propia contraseña.')];
        }

        if ($this->isSuperuser($target) && ! $this->actingUserActiveAsSuperuser($actor)) {
            return ['error' => __('No puedes restablecer la contraseña de un superusuario.')];
        }

        if (! filled($target->email)) {
            return ['error' => __('El usuario no tiene un correo electrónico registrado para recibir el enlace de restablecimiento.')];
        }

        $target->update([
            'password' => Str::password(24),
            'password_updated' => false,
        ]);

        $token = Password::broker()->createToken($target);
        $target->notify(new AccountPasswordSetupNotification(
            $token,
            (string) $target->email,
            context: 'password_reset',
        ));

        return ['error' => null];
    }

    /**
     * @return array{error: string|null}
     */
    public function destroy(User $target, ?User $actor): array
    {
        if ($actor !== null && $target->id === $actor->id) {
            return ['error' => __('No puedes eliminar tu propia cuenta.')];
        }

        if ($this->isSuperuser($target)) {
            if (! $this->actingUserActiveAsSuperuser($actor)) {
                return ['error' => __('No puedes eliminar a un superusuario.')];
            }

            if ($this->isLastActiveSuperuser($target)) {
                return ['error' => __('No puedes eliminar al último superusuario activo.')];
            }
        }

        $target->delete();

        return ['error' => null];
    }

    /**
     * @param  list<int>  $permissionIds
     * @return array{error: string|null}
     */
    public function assignPermissions(User $user, array $permissionIds, ?User $actor = null): array
    {
        $normalized = array_values(array_unique(array_map(static fn ($id): int => (int) $id, $permissionIds)));

        if (! $this->actingUserActiveAsSuperuser($actor)) {
            if ($actor !== null && $user->id === $actor->id) {
                return ['error' => __('No puedes modificar tus propios permisos directos.')];
            }

            if ($this->isSuperuser($user)) {
                return ['error' => __('No puedes modificar los permisos de un superusuario.')];
            }

            if ($normalized !== []) {
                $requestedSlugs = Permission::query()
                    ->whereIn('id', $normalized)
                    ->pluck('slug')
                    ->all();

                $actorSlugs = $actor?->permissionSlugs() ?? [];

                foreach ($requestedSlugs as $slug) {
                    if (
                        str_starts_with($slug, 'roles.')
                        || str_starts_with($slug, 'permissions.')
                        || str_starts_with($slug, 'modules.')
                        || ! in_array($slug, $actorSlugs, true)
                    ) {
                        return ['error' => __('No puedes asignar permisos que tu rol activo no posee.')];
                    }
                }
            }
        }

        $user->permissions()->sync($normalized);

        return ['error' => null];
    }

    /**
     * @param  array<int, int|string>  $roleIds
     * @return array{error: string|null}
     */
    public function assignRoles(User $target, array $roleIds, ?User $actor): array
    {
        $normalized = $this->normalizeRoleIds($roleIds);
        $guardError = $this->roleAssignmentGuardError($target, $normalized, $actor);

        if ($guardError !== null) {
            return ['error' => $guardError];
        }

        $target->roles()->sync($normalized);

        return ['error' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeOptionalFields(array $data): array
    {
        foreach (['state_id', 'municipality_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = ($data[$field] === '' || $data[$field] === null) ? null : (int) $data[$field];
            }
        }
        if (array_key_exists('state_id', $data) && $data['state_id'] === null) {
            $data['municipality_id'] = null;
        }
        if (array_key_exists('address', $data) && $data['address'] === '') {
            $data['address'] = null;
        }

        return $data;
    }

    private function deletePhotoFile(UsersProfile $profile): void
    {
        if (
            $profile->photo_path &&
            ! AvatarCatalog::isPresetPath($profile->photo_path) &&
            Storage::disk('public')->exists($profile->photo_path)
        ) {
            Storage::disk('public')->delete($profile->photo_path);
        }
    }

    private function isSuperuser(User $user): bool
    {
        return $user->roles()->where('roles.slug', Role::SUPERUSER_SLUG)->exists();
    }

    private function isLastActiveSuperuser(User $user): bool
    {
        if ($user->status !== UserStatus::Active || ! $this->isSuperuser($user)) {
            return false;
        }

        return ! User::query()
            ->where('status', UserStatus::Active)
            ->where('id', '!=', $user->id)
            ->whereHas('roles', fn ($query) => $query->where('roles.slug', Role::SUPERUSER_SLUG))
            ->exists();
    }

    private function actingUserActiveAsSuperuser(?User $actor): bool
    {
        return $actor?->activeRole?->slug === Role::SUPERUSER_SLUG;
    }

    private function superuserRole(): ?Role
    {
        return Role::query()->where('slug', Role::SUPERUSER_SLUG)->first();
    }

    /**
     * @param  array<int, int|string>  $roleIds
     * @return array<int, int>
     */
    private function normalizeRoleIds(array $roleIds): array
    {
        return array_values(array_unique(array_map(fn ($id): int => (int) $id, $roleIds)));
    }

    /**
     * @param  array<int, int>  $roleIds
     */
    private function roleAssignmentGuardError(User $target, array $roleIds, ?User $actor): ?string
    {
        $superuserRoleId = $this->superuserRole()?->id;
        $keepsSuperuserRole = $superuserRoleId !== null && in_array($superuserRoleId, $roleIds, true);

        if ($actor !== null && $target->id === $actor->id && $this->isSuperuser($target) && ! $keepsSuperuserRole) {
            return __('No puedes quitarte el rol de superusuario.');
        }

        if ($this->isLastActiveSuperuser($target) && ! $keepsSuperuserRole) {
            return __('No puedes quitar el rol de superusuario al último superusuario activo.');
        }

        if (! $this->actingUserActiveAsSuperuser($actor)) {
            if ($this->isSuperuser($target)) {
                return __('No puedes modificar los roles de un superusuario.');
            }

            if ($superuserRoleId !== null && in_array($superuserRoleId, $roleIds, true)) {
                return __('No puedes asignar el rol de superusuario.');
            }
        }

        return null;
    }

    private function statusChangeGuardError(User $target, ?string $newStatus, ?User $actor): ?string
    {
        if ($newStatus === null || $newStatus === UserStatus::Active->value) {
            return null;
        }

        $inactiveStatuses = [UserStatus::Inactive->value, UserStatus::Archived->value];

        if ($actor !== null && $target->id === $actor->id && in_array($newStatus, $inactiveStatuses, true)) {
            return __('No puedes desactivar tu propia cuenta.');
        }

        if ($this->isSuperuser($target) && ! $this->actingUserActiveAsSuperuser($actor) && in_array($newStatus, $inactiveStatuses, true)) {
            return __('No puedes desactivar la cuenta de un superusuario.');
        }

        if ($this->isLastActiveSuperuser($target) && in_array($newStatus, $inactiveStatuses, true)) {
            return __('No puedes desactivar al último superusuario activo.');
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{items: LengthAwarePaginator, filters: array{search: string, role: string, per_page: int}}
     */
    private function paginatedUsers(array $filters): array
    {
        $search = trim((string) ($filters['search'] ?? ''));
        $role = trim((string) ($filters['role'] ?? ''));
        $perPage = (int) ($filters['per_page'] ?? 10);

        if (! in_array($perPage, [10, 50, 100], true)) {
            $perPage = 10;
        }

        $users = User::query()
            ->with(['roles:id,slug,name,color_class,text_class,icon_svg', 'permissions:id,name,slug,module,description', 'usersProfile'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $like = '%'.$search.'%';
                    $q->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when(in_array($role, UserRole::slugs(), true), function ($query) use ($role): void {
                $query->whereHas('roles', function ($q) use ($role): void {
                    $q->where('slug', $role);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (User $user): array {
                $entitledRoles = $user->entitledRoles();
                $primaryRole = $entitledRoles->first();
                $allRoles = $user->roles;
                $profile = $user->usersProfile->first();

                $profileCompletionFields = [
                    'name' => $user->name,
                    'email' => $user->email,
                    'photo_path' => $profile?->photo_path,
                    'first_name' => $profile?->first_name,
                    'last_name' => $profile?->last_name,
                    'nacionality' => $profile?->nacionality,
                    'dni' => $profile?->dni,
                    'birth_date' => $profile?->birth_date,
                    'gender' => $profile?->gender,
                    'phone_mobile' => $profile?->phone_mobile,
                    'state_id' => $profile?->state_id,
                    'municipality_id' => $profile?->municipality_id,
                    'address' => $profile?->address,
                ];

                $profileCompletionLabels = [
                    'name' => 'Nombre',
                    'email' => 'Correo electrónico',
                    'photo_path' => 'Fotografía',
                    'first_name' => 'Nombres',
                    'last_name' => 'Apellidos',
                    'nacionality' => 'Nacionalidad',
                    'dni' => 'Número de documento',
                    'birth_date' => 'Fecha de nacimiento',
                    'gender' => 'Género',
                    'phone_mobile' => 'Teléfono móvil',
                    'state_id' => 'Estado',
                    'municipality_id' => 'Municipio',
                    'address' => 'Dirección',
                ];

                $missingFields = collect($profileCompletionFields)
                    ->filter(fn ($value): bool => $value === null)
                    ->map(fn ($value, $key): string => $profileCompletionLabels[$key])
                    ->values()
                    ->all();

                $filledFields = count($profileCompletionFields) - count($missingFields);
                $profileCompletion = (int) round(($filledFields / count($profileCompletionFields)) * 100);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'profileCompletion' => $profileCompletion,
                    'missingFields' => $missingFields,
                    'status' => $user->status?->value,
                    'statusLabel' => $user->status?->label(),
                    'statusColorClass' => $user->status?->colorClass(),
                    'role' => $primaryRole?->slug,
                    'roleName' => $primaryRole?->name,
                    'role_ids' => $allRoles->pluck('id')->values()->all(),
                    'passwordUpdated' => $user->password_updated,
                    'roles' => $allRoles->map(fn (Role $r): array => [
                        'slug' => $r->slug,
                        'name' => $r->name,
                        'color_class' => $r->color_class,
                        'text_class' => $r->text_class,
                        'icon_svg' => $r->icon_svg,
                    ])->values()->all(),
                    'permission_ids' => $user->permissions->pluck('id')->values()->all(),
                    'usersProfileId' => $profile?->id,
                    'photoUrl' => $profile?->photo_url,
                    'firstName' => $profile?->first_name,
                    'lastName' => $profile?->last_name,
                    'nacionality' => $profile?->nacionality?->value,
                    'dni' => $profile?->dni,
                    'birthDate' => $profile?->birth_date?->toDateString(),
                    'gender' => $profile?->gender?->value,
                    'phoneMobile' => $profile?->phone_mobile,
                    'phoneLandline' => $profile?->phone_landline,
                    'stateId' => $profile?->state_id,
                    'municipalityId' => $profile?->municipality_id,
                    'address' => $profile?->address,
                    'createdAt' => $user->created_at?->toISOString(),
                    'updatedAt' => $user->updated_at?->toISOString(),
                ];
            });

        return [
            'items' => $users,
            'filters' => [
                'search' => $search,
                'role' => $role,
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * @return array<int, array{id: int, name: string, slug: string, module: string, description: string|null}>
     */
    private function allPermissions(): array
    {
        return Permission::query()
            ->orderBy('module')
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'module', 'description'])
            ->map(fn (Permission $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'module' => $p->module,
                'description' => $p->description,
            ])
            ->all();
    }

    /**
     * @return array<int, array{id: int, value: string, label: string, slug: string, color_class: string|null, text_class: string|null, icon_svg: string|null}>
     */
    private function availableRoles(): array
    {
        $slugs = array_map(fn (UserRole $r): string => $r->value, UserRole::cases());

        $roles = Role::query()
            ->whereIn('slug', $slugs)
            ->get(['id', 'slug', 'name', 'color_class', 'text_class', 'icon_svg'])
            ->keyBy('slug');

        return collect(UserRole::cases())
            ->map(function (UserRole $role) use ($roles): array {
                $dbRole = $roles[$role->value] ?? null;

                return [
                    'id' => $dbRole?->id ?? 0,
                    'value' => $role->value,
                    'label' => $role->label(),
                    'slug' => $role->value,
                    'color_class' => $dbRole?->color_class ?? null,
                    'text_class' => $dbRole?->text_class ?? null,
                    'icon_svg' => $dbRole?->icon_svg ?? null,
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string, colorClass: string}>
     */
    private function availableStatuses(): array
    {
        return collect(UserStatus::cases())
            ->map(fn (UserStatus $status): array => [
                'value' => $status->value,
                'label' => $status->label(),
                'colorClass' => $status->colorClass(),
            ])
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function availableNacionalities(): array
    {
        return collect(Nacionality::cases())
            ->map(fn (Nacionality $nacionality): array => [
                'value' => $nacionality->value,
                'label' => $nacionality->label(),
            ])
            ->all();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function availableGenders(): array
    {
        return collect(Gender::cases())
            ->map(fn (Gender $gender): array => [
                'value' => $gender->value,
                'label' => $gender->label(),
            ])
            ->all();
    }
}
