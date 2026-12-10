<?php

namespace App\Services\AssistanceStaff;

use App\Contracts\AssistanceStaffServiceInterface;
use App\Contracts\GeoCatalogCacheInterface;
use App\Enums\AssistanceArea;
use App\Enums\AssistancePosition;
use App\Enums\EmploymentType;
use App\Enums\WorkShift;
use App\Models\AssistanceStaff;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\UserCreatedTemporaryPassword;
use App\Support\AvatarCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AssistanceStaffService implements AssistanceStaffServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, AssistanceStaff>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = AssistanceStaff::query()->with([
            'user.usersProfile.state:id,name',
            'user.usersProfile.municipality:id,name',
            'user.usersProfile.parish:id,name',
        ]);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $like = "%{$search}%";

            $query->where(function ($builder) use ($like): void {
                $builder
                    ->where('employee_code', 'like', $like)
                    ->orWhere('workstation', 'like', $like)
                    ->orWhere('internal_extension', 'like', $like)
                    ->orWhere('supervisor_name', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhereHas('usersProfile', function ($profileQuery) use ($like): void {
                                $profileQuery
                                    ->where('dni', 'like', $like)
                                    ->orWhere('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like);
                            });
                    });
            });
        }

        if (! empty($filters['position']) && AssistancePosition::tryFrom((string) $filters['position']) !== null) {
            $query->where('position', (string) $filters['position']);
        }

        if (! empty($filters['service_area']) && AssistanceArea::tryFrom((string) $filters['service_area']) !== null) {
            $query->where('service_area', (string) $filters['service_area']);
        }

        if (! empty($filters['shift']) && WorkShift::tryFrom((string) $filters['shift']) !== null) {
            $query->where('shift', (string) $filters['shift']);
        }

        if (! empty($filters['employment_type']) && EmploymentType::tryFrom((string) $filters['employment_type']) !== null) {
            $query->where('employment_type', (string) $filters['employment_type']);
        }

        if (($filters['status'] ?? null) === 'active') {
            $query->where('is_active', true);
        } elseif (($filters['status'] ?? null) === 'inactive') {
            $query->where('is_active', false);
        }

        $perPage = (int) ($filters['per_page'] ?? 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array{
     *     status: 'available'|'already_staff'|'not_found',
     *     user: array<string, mixed>|null,
     * }
     */
    public function findLinkableUserByEmail(string $email): array
    {
        $normalized = strtolower(trim($email));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->with(['usersProfile', 'assistanceStaff'])
            ->first();

        if ($user === null) {
            return [
                'status' => 'not_found',
                'user' => null,
            ];
        }

        if ($user->assistanceStaff !== null) {
            return [
                'status' => 'already_staff',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
            ];
        }

        $profile = $user->usersProfile->first();

        return [
            'status' => 'available',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status?->value ?? 'active',
                'photoUrl' => $profile?->photo_url,
                'firstName' => $profile?->first_name ?? '',
                'lastName' => $profile?->last_name ?? '',
                'nacionality' => $profile?->nacionality?->value ?? 'V',
                'dni' => $profile?->dni ?? '',
                'birthDate' => $profile?->birth_date?->toDateString() ?? '',
                'gender' => $profile?->gender?->value ?? 'M',
                'phoneMobile' => $profile?->phone_mobile ?? '',
                'phoneLandline' => $profile?->phone_landline ?? '',
                'stateId' => $profile?->state_id,
                'municipalityId' => $profile?->municipality_id,
                'parishId' => $profile?->parish_id,
                'address' => $profile?->address ?? '',
            ],
        ];
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function getStateOptions(): array
    {
        return $this->geoCache->activeStates();
    }

    /**
     * @return list<array{id: int, name: string, state_id: int|null}>
     */
    public function getMunicipalityOptions(): array
    {
        return $this->geoCache->activeMunicipalities();
    }

    /**
     * @return list<array{id: int, name: string, municipality_id: int}>
     */
    public function getParishOptions(): array
    {
        return $this->geoCache->activeParishes();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{staff: AssistanceStaff, temporaryPassword: string|null}
     */
    public function store(array $data, ?UploadedFile $photo = null): array
    {
        $data = $this->normalizeLocation($data);

        return DB::transaction(function () use ($data, $photo): array {
            $temporaryPassword = null;
            $fullName = trim($data['first_name'].' '.$data['last_name']);
            $staffRole = Role::query()->firstOrCreate(
                ['slug' => 'asistencial'],
                ['name' => 'Asistencial']
            );

            if (! empty($data['existing_user_id'])) {
                /** @var User $user */
                $user = User::query()->findOrFail((int) $data['existing_user_id']);
                $user->update([
                    'name' => $fullName,
                    'email' => $data['email'],
                    'status' => $data['status'],
                ]);
                $user->roles()->syncWithoutDetaching([$staffRole->id]);
            } else {
                $temporaryPassword = Str::password(16);
                $user = User::query()->create([
                    'name' => $fullName,
                    'email' => $data['email'],
                    'status' => $data['status'],
                    'password' => $temporaryPassword,
                    'password_updated' => false,
                ]);
                $user->roles()->sync([$staffRole->id]);
            }

            $profile = $this->upsertProfile($user, $data);

            if ($photo !== null) {
                $this->storeProfilePhoto($profile, $photo);
            } elseif (! empty($data['avatar_preset'])) {
                $this->applyAvatarPreset($profile, (string) $data['avatar_preset']);
            }

            $attributes = [
                'employee_code' => $data['employee_code'] ?? null,
                'position' => $data['position'],
                'service_area' => $data['service_area'] ?? null,
                'shift' => $data['shift'] ?? null,
                'employment_type' => $data['employment_type'] ?? null,
                'hire_date' => $data['hire_date'] ?? null,
                'workstation' => $data['workstation'] ?? null,
                'internal_extension' => $data['internal_extension'] ?? null,
                'supervisor_name' => $data['supervisor_name'] ?? null,
                'has_biosecurity_training' => array_key_exists('has_biosecurity_training', $data)
                    ? (bool) $data['has_biosecurity_training']
                    : false,
                'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
                'operational_notes' => $data['operational_notes'] ?? null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ];

            /** @var AssistanceStaff|null $trashed */
            $trashed = AssistanceStaff::withTrashed()
                ->where('user_id', $user->id)
                ->first();

            if ($trashed !== null && $trashed->trashed()) {
                $trashed->restore();
                $trashed->update(array_merge($attributes, [
                    'created_by_user_id' => $trashed->created_by_user_id ?? auth()->id(),
                ]));
                $staff = $trashed;
            } else {
                $staff = AssistanceStaff::query()->create(array_merge($attributes, [
                    'user_id' => $user->id,
                    'created_by_user_id' => auth()->id(),
                ]));
            }

            if ($temporaryPassword !== null) {
                $user->notify(new UserCreatedTemporaryPassword($temporaryPassword));
            }

            return [
                'staff' => $staff->refresh(),
                'temporaryPassword' => $temporaryPassword,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        AssistanceStaff $staff,
        array $data,
        ?UploadedFile $photo = null,
        bool $removePhoto = false,
    ): AssistanceStaff {
        $data = $this->normalizeLocation($data);

        return DB::transaction(function () use ($staff, $data, $photo, $removePhoto): AssistanceStaff {
            $user = $staff->user;
            $fullName = trim($data['first_name'].' '.$data['last_name']);

            $user->update([
                'name' => $fullName,
                'email' => $data['email'],
                'status' => $data['status'],
            ]);

            $profile = $this->upsertProfile($user, $data);

            if ($photo !== null) {
                $this->storeProfilePhoto($profile, $photo);
            } elseif (! empty($data['avatar_preset'])) {
                $this->applyAvatarPreset($profile, (string) $data['avatar_preset']);
            } elseif ($removePhoto) {
                $this->deleteProfilePhoto($profile);
                $profile->update(['photo_path' => null]);
            }

            $payload = [
                'employee_code' => $data['employee_code'] ?? null,
                'position' => $data['position'],
                'service_area' => $data['service_area'] ?? null,
                'shift' => $data['shift'] ?? null,
                'employment_type' => $data['employment_type'] ?? null,
                'hire_date' => $data['hire_date'] ?? null,
                'workstation' => $data['workstation'] ?? null,
                'internal_extension' => $data['internal_extension'] ?? null,
                'supervisor_name' => $data['supervisor_name'] ?? null,
                'emergency_contact_name' => $data['emergency_contact_name'] ?? null,
                'emergency_contact_phone' => $data['emergency_contact_phone'] ?? null,
                'operational_notes' => $data['operational_notes'] ?? null,
            ];

            if (array_key_exists('has_biosecurity_training', $data)) {
                $payload['has_biosecurity_training'] = (bool) $data['has_biosecurity_training'];
            }

            if (array_key_exists('is_active', $data)) {
                $payload['is_active'] = (bool) $data['is_active'];
            }

            $staff->update($payload);

            return $staff->refresh();
        });
    }

    public function toggleActive(AssistanceStaff $staff): AssistanceStaff
    {
        $staff->update(['is_active' => ! $staff->is_active]);

        return $staff->refresh();
    }

    public function destroy(AssistanceStaff $staff): bool
    {
        return (bool) $staff->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeLocation(array $data): array
    {
        foreach (['state_id', 'municipality_id', 'parish_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = ($data[$field] === '' || $data[$field] === null) ? null : (int) $data[$field];
            }
        }

        if (($data['state_id'] ?? null) === null) {
            $data['municipality_id'] = null;
            $data['parish_id'] = null;
        } elseif (($data['municipality_id'] ?? null) === null) {
            $data['parish_id'] = null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function upsertProfile(User $user, array $data): UsersProfile
    {
        $profileData = [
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
            'parish_id' => $data['parish_id'] ?? null,
            'address' => $data['address'] ?? null,
        ];

        $profile = $user->usersProfile()->first();

        if ($profile === null) {
            return UsersProfile::query()->create(array_merge($profileData, [
                'user_id' => $user->id,
                'created_by_user_id' => auth()->id(),
            ]));
        }

        $profile->update($profileData);

        return $profile->refresh();
    }

    protected function storeProfilePhoto(UsersProfile $profile, UploadedFile $photo): void
    {
        $this->deleteProfilePhoto($profile);

        $extension = strtolower($photo->getClientOriginalExtension() ?: 'jpg');
        $filename = sprintf('%s-%s.%s', $profile->id, (string) Str::ulid(), $extension);
        $path = $photo->storeAs(
            "users-profiles/photos/{$profile->id}",
            $filename,
            'public',
        );

        $profile->update(['photo_path' => $path]);
    }

    protected function applyAvatarPreset(UsersProfile $profile, string $avatarPreset): void
    {
        $this->deleteProfilePhoto($profile);
        $profile->update(['photo_path' => $avatarPreset]);
    }

    protected function deleteProfilePhoto(UsersProfile $profile): void
    {
        if (
            $profile->photo_path &&
            ! AvatarCatalog::isPresetPath($profile->photo_path) &&
            Storage::disk('public')->exists($profile->photo_path)
        ) {
            Storage::disk('public')->delete($profile->photo_path);
        }
    }
}
