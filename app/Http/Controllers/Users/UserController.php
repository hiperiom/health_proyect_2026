<?php

namespace App\Http\Controllers\Users;

use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AssignRolesRequest;
use App\Http\Requests\Users\CheckDniRequest;
use App\Http\Requests\Users\CheckEmailRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\Municipality;
use App\Models\Permission;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\UserCreatedTemporaryPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('users/Index', [
            ...$this->paginatedUsers($request),
            'availableRoles' => $this->availableRoles(),
            'allPermissions' => $this->allPermissions(),
            'availableStatuses' => $this->availableStatuses(),
            'availableNacionalities' => $this->availableNacionalities(),
            'availableGenders' => $this->availableGenders(),
            'availableStates' => $this->availableStates(),
            'availableMunicipalities' => $this->availableMunicipalities(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $temporaryPassword = Str::password(16);

        // Normalizar campos opcionales: "" → null, y convertir IDs a enteros.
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

        DB::transaction(function () use ($data, $temporaryPassword) {
            $user = User::create([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'email' => $data['email'],
                'status' => $data['status'],
                'password' => $temporaryPassword,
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
                'created_by_user_id' => auth()->id(),
            ]);

            $user->notify(new UserCreatedTemporaryPassword($temporaryPassword));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Usuario creado exitosamente.')]);
        Inertia::flash('temporary_password', $temporaryPassword);

        return to_route('users.index');
    }

    public function edit(Request $request, User $user): Response
    {
        $user->load(['roles:id,slug,name', 'permissions:id', 'usersProfile']);
        $profile = $user->usersProfile->first();

        return Inertia::render('users/Index', [
            ...$this->paginatedUsers($request),
            'item' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status?->value,
                'role_ids' => $user->roles->pluck('id')->values()->all(),
                'permission_ids' => $user->permissions
                    ->pluck('id')
                    ->values()
                    ->all(),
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
            'availableStates' => $this->availableStates(),
            'availableMunicipalities' => $this->availableMunicipalities(),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $roleIds = $data['role_ids'] ?? null;
        unset($data['role_ids']);

        if ($roleIds !== null) {
            $roleIds = $this->normalizeRoleIds($roleIds);

            $roleGuardError = $this->roleAssignmentGuardError($user, $roleIds);
            if ($roleGuardError !== null) {
                return $this->denyWithError($roleGuardError);
            }
        }

        $statusGuardError = $this->statusChangeGuardError($user, $data['status'] ?? null);
        if ($statusGuardError !== null) {
            return $this->denyWithError($statusGuardError);
        }

        // Normalizar campos opcionales: "" → null, y convertir IDs a enteros.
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

        DB::transaction(function () use ($user, $data, $roleIds) {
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
                $profile = $user->usersProfile->first();
                $userFields['name'] = trim(
                    ($firstName ?? $profile?->first_name ?? '').' '.($lastName ?? $profile?->last_name ?? '')
                );
            }

            if ($userFields !== []) {
                $user->update($userFields);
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

            $profile = $user->usersProfile->first();

            if ($profileFields !== []) {
                if ($profile === null) {
                    // Si no existe el perfil, crear uno nuevo
                    UsersProfile::create(array_merge($profileFields, [
                        'user_id' => $user->id,
                        'created_by_user_id' => auth()->id(),
                    ]));
                } else {
                    // Si existe, actualizar
                    $profile->update($profileFields);
                }
            }

            if ($roleIds !== null) {
                $user->roles()->sync($roleIds);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Usuario actualizado exitosamente.')]);

        return to_route('users.index');
    }

    public function checkEmail(CheckEmailRequest $request): JsonResponse
    {
        $email = trim((string) $request->validated('email'));
        $ignoreUserId = $request->validated('ignore_id');

        $exists = User::query()
            ->when($ignoreUserId !== null, fn ($query) => $query->where('id', '!=', $ignoreUserId))
            ->where('email', $email)
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    public function checkDni(CheckDniRequest $request): JsonResponse
    {
        $dni = trim((string) $request->validated('dni'));
        $ignoreUserId = $request->validated('ignore_id');

        $profile = UsersProfile::query()
            ->when($ignoreUserId !== null, fn ($query) => $query->where('user_id', '!=', $ignoreUserId))
            ->where('dni', $dni)
            ->first();

        return response()->json([
            'exists' => $profile !== null,
        ]);
    }

    public function photoStore(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
        ]);

        $profile = $user->usersProfile->first();

        if ($profile === null) {
            return $this->denyWithError(__('Primero debe completar y guardar los datos del perfil del usuario antes de subir una fotografía.'));
        }

        $this->deletePhotoFile($profile);

        $extension = $request->file('photo')->getClientOriginalExtension();
        $filename = sprintf('%s-%s.%s', $profile->id, (string) Str::ulid(), strtolower($extension));
        $path = $request->file('photo')->storeAs(
            "users-profiles/photos/{$profile->id}",
            $filename,
            'public',
        );

        $profile->update(['photo_path' => $path]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto de perfil actualizada.')]);
        Inertia::flash('userProfilePhotoUrl', $profile->fresh()->photo_url);

        return back();
    }

    public function photoDestroy(User $user): RedirectResponse
    {
        $profile = $user->usersProfile->first();

        if ($profile === null) {
            return $this->denyWithError(__('El usuario no tiene un perfil asociado.'));
        }

        $this->deletePhotoFile($profile);
        $profile->update(['photo_path' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto de perfil eliminada.')]);
        Inertia::flash('userProfilePhotoUrl', null);

        return back();
    }

    public function resetPassword(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return $this->denyWithError(__('No puedes restablecer tu propia contraseña.'));
        }

        if ($this->isSuperuser($user) && ! $this->actingUserActiveAsSuperuser()) {
            return $this->denyWithError(__('No puedes restablecer la contraseña de un superusuario.'));
        }

        $temporaryPassword = Str::password(16);

        $user->update([
            'password' => $temporaryPassword,
            'password_updated' => false,
        ]);

        $user->notify(new UserCreatedTemporaryPassword($temporaryPassword));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Contraseña temporal enviada al usuario.')]);

        return to_route('users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return $this->denyWithError(__('No puedes eliminar tu propia cuenta.'));
        }

        if ($this->isSuperuser($user)) {
            if (! $this->actingUserActiveAsSuperuser()) {
                return $this->denyWithError(__('No puedes eliminar a un superusuario.'));
            }

            if ($this->isLastActiveSuperuser($user)) {
                return $this->denyWithError(__('No puedes eliminar al último superusuario activo.'));
            }
        }

        $user->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Usuario eliminado exitosamente.')]);

        return to_route('users.index');
    }

    public function assignPermissions(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'permission_ids' => ['present', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $permissionIds = array_values(array_unique($data['permission_ids'] ?? []));

        $user->permissions()->sync($permissionIds);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permisos actualizados exitosamente.')]);

        return to_route('users.index');
    }

    public function assignRoles(AssignRolesRequest $request, User $user): RedirectResponse
    {
        $data = $request->validated();
        $roleIds = $this->normalizeRoleIds($data['role_ids'] ?? []);

        $roleGuardError = $this->roleAssignmentGuardError($user, $roleIds);
        if ($roleGuardError !== null) {
            return $this->denyWithError($roleGuardError);
        }

        $user->roles()->sync($roleIds);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Roles actualizados exitosamente.')]);

        return to_route('users.index');
    }

    protected function deletePhotoFile(UsersProfile $profile): void
    {
        if ($profile->photo_path && Storage::disk('public')->exists($profile->photo_path)) {
            Storage::disk('public')->delete($profile->photo_path);
        }
    }

    /**
     * Flash an error toast and redirect back when a user tries to
     * manipulate their own account in a way that could lock them out.
     */
    private function denyWithError(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }

    /**
     * Determine whether the given user holds the superuser role.
     */
    private function isSuperuser(User $user): bool
    {
        return $user->roles()->where('roles.slug', Role::SUPERUSER_SLUG)->exists();
    }

    /**
     * Determine whether the given user is the only active superuser.
     */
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

    /**
     * Determine whether the authenticated user is currently active as
     * superuser, the only actor allowed to manage superusers.
     */
    private function actingUserActiveAsSuperuser(): bool
    {
        return auth()->user()?->activeRole?->slug === Role::SUPERUSER_SLUG;
    }

    private function superuserRole(): ?Role
    {
        return Role::query()->where('slug', Role::SUPERUSER_SLUG)->first();
    }

    /**
     * Normalize a set of role ids to unique integers.
     *
     * @param  array<int, int|string>  $roleIds
     * @return array<int, int>
     */
    private function normalizeRoleIds(array $roleIds): array
    {
        return array_values(array_unique(array_map(fn ($id): int => (int) $id, $roleIds)));
    }

    /**
     * Return an error message when the role assignment would let the
     * actor lock themselves out or escalate privileges, or null when
     * the assignment is allowed.
     *
     * @param  array<int, int>  $roleIds
     */
    private function roleAssignmentGuardError(User $target, array $roleIds): ?string
    {
        $superuserRoleId = $this->superuserRole()?->id;
        $keepsSuperuserRole = $superuserRoleId !== null && in_array($superuserRoleId, $roleIds, true);

        if ($target->id === auth()->id() && $this->isSuperuser($target) && ! $keepsSuperuserRole) {
            return __('No puedes quitarte el rol de superusuario.');
        }

        if ($this->isLastActiveSuperuser($target) && ! $keepsSuperuserRole) {
            return __('No puedes quitar el rol de superusuario al último superusuario activo.');
        }

        if (! $this->actingUserActiveAsSuperuser()) {
            if ($this->isSuperuser($target)) {
                return __('No puedes modificar los roles de un superusuario.');
            }

            if ($superuserRoleId !== null && in_array($superuserRoleId, $roleIds, true)) {
                return __('No puedes asignar el rol de superusuario.');
            }
        }

        return null;
    }

    /**
     * Return an error message when the status change would let the
     * actor lock themselves out, or null when the change is allowed.
     */
    private function statusChangeGuardError(User $target, ?string $newStatus): ?string
    {
        if ($newStatus === null || $newStatus === UserStatus::Active->value) {
            return null;
        }

        $inactiveStatuses = [UserStatus::Inactive->value, UserStatus::Archived->value];

        if ($target->id === auth()->id() && in_array($newStatus, $inactiveStatuses, true)) {
            return __('No puedes desactivar tu propia cuenta.');
        }

        if ($this->isLastActiveSuperuser($target) && in_array($newStatus, $inactiveStatuses, true)) {
            return __('No puedes desactivar al último superusuario activo.');
        }

        return null;
    }

    /**
     * Build the paginated users list and active filters shared by index and edit views.
     *
     * @return array{items: LengthAwarePaginator, filters: array{search: string, role: string, per_page: int}}
     */
    private function paginatedUsers(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $role = trim((string) $request->query('role', ''));
        $perPage = (int) $request->query('per_page', 10);

        if (! in_array($perPage, [10, 50, 100], true)) {
            $perPage = 10;
        }

        $users = User::query()
            ->with(['roles:id,slug,name,color_class,text_class,icon_svg', 'permissions:id,name,slug,module,description', 'usersProfile'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $like = '%'.$search.'%';
                    $q->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when(in_array($role, UserRole::slugs(), true), function ($query) use ($role) {
                $query->whereHas('roles', function ($q) use ($role) {
                    $q->where('slug', $role);
                });
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function (User $user) {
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
                    'role_ids' => $allRoles
                        ->pluck('id')
                        ->values()
                        ->all(),
                    'passwordUpdated' => $user->password_updated,
                    'roles' => $allRoles
                        ->map(fn (Role $r): array => [
                            'slug' => $r->slug,
                            'name' => $r->name,
                            'color_class' => $r->color_class,
                            'text_class' => $r->text_class,
                            'icon_svg' => $r->icon_svg,
                        ])
                        ->values()
                        ->all(),
                    'permission_ids' => $user->permissions
                        ->pluck('id')
                        ->values()
                        ->all(),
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
            ->map(fn (Permission $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'module' => $p->module,
                'description' => $p->description,
            ])
            ->all();
    }

    /** @return array<int, array{id: int, value: int, label: string, slug: string, color_class: string|null, text_class: string|null, icon_svg: string|null}> */
    private function availableRoles(): array
    {
        $slugs = array_map(fn (UserRole $r) => $r->value, UserRole::cases());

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

    /** @return array<int, array{value: string, label: string, colorClass: string}> */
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

    /** @return array<int, array{value: string, label: string}> */
    private function availableNacionalities(): array
    {
        return collect(Nacionality::cases())
            ->map(fn (Nacionality $nacionality): array => [
                'value' => $nacionality->value,
                'label' => $nacionality->label(),
            ])
            ->all();
    }

    /** @return array<int, array{value: string, label: string}> */
    private function availableGenders(): array
    {
        return collect(Gender::cases())
            ->map(fn (Gender $gender): array => [
                'value' => $gender->value,
                'label' => $gender->label(),
            ])
            ->all();
    }

    /** @return array<int, array{id: int, name: string}> */
    private function availableStates(): array
    {
        return State::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (State $state): array => [
                'id' => $state->id,
                'name' => $state->name,
            ])
            ->all();
    }

    /** @return array<int, array{id: int, name: string, state_id: int}> */
    private function availableMunicipalities(): array
    {
        return Municipality::query()
            ->orderBy('name')
            ->get(['id', 'name', 'state_id'])
            ->map(fn (Municipality $municipality): array => [
                'id' => $municipality->id,
                'name' => $municipality->name,
                'state_id' => $municipality->state_id,
            ])
            ->all();
    }
}
