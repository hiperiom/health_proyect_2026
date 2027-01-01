<?php

namespace App\Services\Doctor;

use App\Contracts\DoctorServiceInterface;
use App\Contracts\GeoCatalogCacheInterface;
use App\Enums\AppointmentBookingStatus;
use App\Models\Ambulatory;
use App\Models\AppointmentBooking;
use App\Models\AppointmentSchedule;
use App\Models\Doctor;
use App\Models\DoctorBranchSpecialty;
use App\Models\HealthCenter;
use App\Models\MedicalSpecialty;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\AccountPasswordSetupNotification;
use App\Support\AvatarCatalog;
use App\Support\RichTextSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DoctorService implements DoctorServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
        protected FacilitySpecialtySyncService $facilitySpecialtySync,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $today = CarbonImmutable::now((string) config('app.clinic_timezone', 'America/Caracas'))->toDateString();

        $query = Doctor::query()->with([
            'user.usersProfile.state:id,name',
            'user.usersProfile.municipality:id,name',
            'user.usersProfile.parish:id,name',
            'specialties:id,name,parent_id',
            'healthCenters:id,name',
            'ambulatories' => fn ($q) => $q->select(['ambulatories.id', 'ambulatories.name', 'ambulatories.health_center_id'])->with('healthCenter:id,name'),
            'branchSpecialtyAssignments:id,doctor_id,ambulatory_id,medical_specialty_id',
            'titles',
            'appointmentSchedules' => fn ($q) => $q
                ->select(['id', 'doctor_id', 'work_days', 'start_date', 'end_date', 'is_active'])
                ->where('is_active', true)
                ->where(function ($dateQuery) use ($today): void {
                    $dateQuery->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', $today);
                }),
        ]);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $like = "%{$search}%";

            $query->where(function ($builder) use ($like): void {
                $builder
                    ->where('license_number', 'like', $like)
                    ->orWhere('bio', 'like', $like)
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
                    })
                    ->orWhereHas('specialties', function ($specialtyQuery) use ($like): void {
                        $specialtyQuery->where('name', 'like', $like);
                    });
            });
        }

        if (! empty($filters['specialty_id']) && ctype_digit((string) $filters['specialty_id'])) {
            $specialtyId = (int) $filters['specialty_id'];
            $query->whereHas('specialties', fn ($q) => $q->where('medical_specialties.id', $specialtyId));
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

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $this->attachUpcomingBookingCounts($paginator->getCollection(), $today);
        $this->attachScheduleRenewalMeta($paginator->getCollection(), $today);

        return $paginator;
    }

    /**
     * Attach total renewable schedules count and latest end date per doctor in a single query
     * so /doctors can expose "Renovar agenda" and "Agenda vencida" accurately without N+1 queries.
     *
     * @param  Collection<int, Doctor>  $doctors
     */
    protected function attachScheduleRenewalMeta(Collection $doctors, string $today): void
    {
        $doctorIds = $doctors->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        if ($doctorIds === []) {
            return;
        }

        $aggregates = AppointmentSchedule::query()
            ->whereIn('doctor_id', $doctorIds)
            ->selectRaw('doctor_id, COUNT(*) as total_count, MAX(end_date) as latest_end_date')
            ->groupBy('doctor_id')
            ->get()
            ->keyBy(static fn (AppointmentSchedule $row): int => (int) $row->doctor_id);

        foreach ($doctors as $doctor) {
            $row = $aggregates->get((int) $doctor->id);
            $totalCount = $row !== null ? (int) $row->getAttribute('total_count') : 0;
            $rawLatestEnd = $row?->getAttribute('latest_end_date');
            $latestEndDate = $rawLatestEnd !== null
                ? CarbonImmutable::parse((string) $rawLatestEnd)->toDateString()
                : null;

            $doctor->setAttribute('renewable_schedules_count', $totalCount);
            $doctor->setAttribute('latest_schedule_end_date', $latestEndDate);
            $doctor->setAttribute('has_expired_schedule', $totalCount > 0 && $latestEndDate !== null && $latestEndDate < $today);
        }
    }

    /**
     * Attach active upcoming appointment counts grouped by ISO weekday (1=Mon..7=Sun)
     * in a single query to avoid N+1 overhead across PostgreSQL, MySQL, and SQLite.
     *
     * @param  Collection<int, Doctor>  $doctors
     */
    protected function attachUpcomingBookingCounts(Collection $doctors, string $today): void
    {
        $doctorIds = $doctors->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->values()
            ->all();

        if ($doctorIds === []) {
            return;
        }

        $bookings = AppointmentBooking::query()
            ->whereIn('doctor_id', $doctorIds)
            ->whereNotNull('appointment_date')
            ->whereDate('appointment_date', '>=', $today)
            ->whereNotIn('status', [
                AppointmentBookingStatus::Cancelled->value,
                AppointmentBookingStatus::Expired->value,
                AppointmentBookingStatus::NoShow->value,
            ])
            ->get(['doctor_id', 'appointment_date']);

        $grouped = [];

        foreach ($bookings as $booking) {
            if ($booking->doctor_id === null || $booking->appointment_date === null) {
                continue;
            }

            $doctorId = (int) $booking->doctor_id;
            $weekday = (int) $booking->appointment_date->dayOfWeekIso;
            $grouped[$doctorId][$weekday] = ($grouped[$doctorId][$weekday] ?? 0) + 1;
        }

        foreach ($doctors as $doctor) {
            $counts = [];

            for ($day = 1; $day <= 7; $day += 1) {
                $counts[$day] = (int) ($grouped[(int) $doctor->id][$day] ?? 0);
            }

            $doctor->setAttribute('weekday_booking_counts', $counts);
        }
    }

    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getSpecialtyOptions(): array
    {
        return MedicalSpecialty::query()
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->map(fn (MedicalSpecialty $specialty): array => [
                'id' => $specialty->id,
                'name' => $specialty->name,
                'parent_id' => $specialty->parent_id,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *     id: int,
     *     name: string,
     *     centerTypeLabel: string,
     *     branches: list<array{id: int, name: string, health_center_id: int}>
     * }>
     */
    public function getHealthCenterOptions(): array
    {
        return HealthCenter::query()
            ->where('is_active', true)
            ->with([
                'branches' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->select(['id', 'health_center_id', 'name']),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'center_type'])
            ->map(fn (HealthCenter $center): array => [
                'id' => $center->id,
                'name' => $center->name,
                'centerTypeLabel' => $center->center_type_label,
                'branches' => $center->branches
                    ->map(fn (Ambulatory $branch): array => [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'health_center_id' => (int) $branch->health_center_id,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{
     *     status: 'available'|'already_doctor'|'not_found',
     *     user: array<string, mixed>|null,
     * }
     */
    public function findLinkableUserByEmail(string $email): array
    {
        $normalized = strtolower(trim($email));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->with(['usersProfile', 'doctor'])
            ->first();

        if ($user === null) {
            return [
                'status' => 'not_found',
                'user' => null,
            ];
        }

        if ($user->doctor !== null) {
            return [
                'status' => 'already_doctor',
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
     * @return array{doctor: Doctor, passwordSetupSent: bool}
     */
    public function store(
        array $data,
        ?UploadedFile $photo = null,
        ?UploadedFile $signature = null,
        ?UploadedFile $stamp = null,
    ): array {
        $data = $this->normalizeLocation($data);

        return DB::transaction(function () use ($data, $photo, $signature, $stamp): array {
            $isNewUser = false;
            $fullName = trim($data['first_name'].' '.$data['last_name']);
            $doctorRole = Role::query()->firstOrCreate(
                ['slug' => 'doctor'],
                ['name' => 'Doctor']
            );

            if (! empty($data['existing_user_id'])) {
                /** @var User $user */
                $user = User::query()->findOrFail((int) $data['existing_user_id']);
                $user->update([
                    'name' => $fullName,
                    'email' => $data['email'],
                    'status' => $data['status'],
                ]);
                $user->roles()->syncWithoutDetaching([$doctorRole->id]);
            } else {
                $isNewUser = true;
                $user = User::query()->create([
                    'name' => $fullName,
                    'email' => $data['email'],
                    'status' => $data['status'],
                    'password' => Str::password(24),
                    'password_updated' => false,
                ]);
                $user->roles()->sync([$doctorRole->id]);
            }

            $profile = $this->upsertProfile($user, $data);

            if ($photo !== null) {
                $this->storeProfilePhoto($profile, $photo);
            } elseif (! empty($data['avatar_preset'])) {
                $this->applyAvatarPreset($profile, (string) $data['avatar_preset']);
            }

            /** @var Doctor|null $trashed */
            $trashed = Doctor::withTrashed()
                ->where('user_id', $user->id)
                ->first();

            if ($trashed !== null && $trashed->trashed()) {
                $trashed->restore();
                $trashed->update([
                    'professional_prefix' => $data['professional_prefix'] ?? null,
                    'license_number' => $data['license_number'] ?? null,
                    'hire_date' => $data['hire_date'] ?? null,
                    'bio' => RichTextSanitizer::sanitize(is_string($data['bio'] ?? null) ? $data['bio'] : null),
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    'created_by_user_id' => $trashed->created_by_user_id ?? auth()->id(),
                ]);
                $doctor = $trashed;
            } else {
                $doctor = Doctor::query()->create([
                    'user_id' => $user->id,
                    'professional_prefix' => $data['professional_prefix'] ?? null,
                    'license_number' => $data['license_number'] ?? null,
                    'hire_date' => $data['hire_date'] ?? null,
                    'bio' => RichTextSanitizer::sanitize(is_string($data['bio'] ?? null) ? $data['bio'] : null),
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    'created_by_user_id' => auth()->id(),
                ]);
            }

            if ($signature !== null) {
                $this->storeSignature($doctor, $signature);
            }

            if ($stamp !== null) {
                $this->storeStamp($doctor, $stamp);
            }

            $doctor->specialties()->sync($this->normalizeIds($data['specialty_ids'] ?? []));
            $this->syncFacilities($doctor, $user, $data, isCreate: true);
            $this->syncTitles($doctor, $data['titles'] ?? []);

            $passwordSetupSent = $isNewUser && filled($user->email);

            if ($passwordSetupSent) {
                DB::afterCommit(static function () use ($user): void {
                    $token = Password::broker()->createToken($user);
                    $user->notify(new AccountPasswordSetupNotification($token, (string) $user->email));
                });
            }

            return [
                'doctor' => $doctor->refresh(),
                'passwordSetupSent' => $passwordSetupSent,
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Doctor $doctor,
        array $data,
        ?UploadedFile $photo = null,
        bool $removePhoto = false,
        ?UploadedFile $signature = null,
        bool $removeSignature = false,
        ?UploadedFile $stamp = null,
        bool $removeStamp = false,
    ): Doctor {
        $data = $this->normalizeLocation($data);

        return DB::transaction(function () use ($doctor, $data, $photo, $removePhoto, $signature, $removeSignature, $stamp, $removeStamp): Doctor {
            $user = $doctor->user;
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

            $doctorPayload = [
                'professional_prefix' => $data['professional_prefix'] ?? null,
                'license_number' => $data['license_number'] ?? null,
                'hire_date' => $data['hire_date'] ?? null,
                'bio' => RichTextSanitizer::sanitize(is_string($data['bio'] ?? null) ? $data['bio'] : null),
            ];

            if (array_key_exists('is_active', $data)) {
                $doctorPayload['is_active'] = (bool) $data['is_active'];
            }

            $doctor->update($doctorPayload);

            if ($signature !== null) {
                $this->storeSignature($doctor, $signature);
            } elseif ($removeSignature) {
                $this->deleteSignature($doctor);
                $doctor->update(['signature_path' => null]);
            }

            if ($stamp !== null) {
                $this->storeStamp($doctor, $stamp);
            } elseif ($removeStamp) {
                $this->deleteStamp($doctor);
                $doctor->update(['stamp_path' => null]);
            }

            $doctor->specialties()->sync($this->normalizeIds($data['specialty_ids'] ?? []));
            $this->syncFacilities($doctor, $user, $data, isCreate: false);
            $this->syncTitles($doctor, $data['titles'] ?? []);

            return $doctor->refresh();
        });
    }

    public function toggleActive(Doctor $doctor): Doctor
    {
        $doctor->update(['is_active' => ! $doctor->is_active]);

        $this->facilitySpecialtySync->syncForFacilities(
            $doctor->ambulatories()->pluck('ambulatories.id')->all(),
            $doctor->healthCenters()->pluck('health_centers.id')->all(),
        );

        return $doctor->refresh();
    }

    public function destroy(Doctor $doctor): bool
    {
        $branchIds = $doctor->ambulatories()->pluck('ambulatories.id')->all();
        $centerIds = $doctor->healthCenters()->pluck('health_centers.id')->all();

        $deleted = (bool) $doctor->delete();

        $this->facilitySpecialtySync->syncForFacilities($branchIds, $centerIds);

        return $deleted;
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

    protected function storeSignature(Doctor $doctor, UploadedFile $signature): void
    {
        $this->deleteSignature($doctor);

        $extension = strtolower($signature->getClientOriginalExtension() ?: 'png');
        $filename = sprintf('%s-%s.%s', $doctor->id, (string) Str::ulid(), $extension);
        $path = $signature->storeAs(
            "doctors/signatures/{$doctor->id}",
            $filename,
            'public',
        );

        $doctor->update(['signature_path' => $path]);
    }

    protected function deleteSignature(Doctor $doctor): void
    {
        if ($doctor->signature_path && Storage::disk('public')->exists($doctor->signature_path)) {
            Storage::disk('public')->delete($doctor->signature_path);
        }
    }

    protected function storeStamp(Doctor $doctor, UploadedFile $stamp): void
    {
        $this->deleteStamp($doctor);

        $filename = sprintf('%s-%s.png', $doctor->id, (string) Str::ulid());
        $path = $stamp->storeAs(
            "doctors/stamps/{$doctor->id}",
            $filename,
            'public',
        );

        $doctor->update(['stamp_path' => $path]);
    }

    protected function deleteStamp(Doctor $doctor): void
    {
        if ($doctor->stamp_path && Storage::disk('public')->exists($doctor->stamp_path)) {
            Storage::disk('public')->delete($doctor->stamp_path);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $titles
     */
    protected function syncTitles(Doctor $doctor, array $titles): void
    {
        $doctor->titles()->delete();

        $rows = [];
        foreach (array_values($titles) as $index => $entry) {
            $titleText = trim((string) ($entry['title'] ?? ''));
            if ($titleText === '') {
                continue;
            }

            $institution = isset($entry['institution']) && trim((string) $entry['institution']) !== ''
                ? trim((string) $entry['institution'])
                : null;
            $year = isset($entry['year']) && $entry['year'] !== '' && $entry['year'] !== null
                ? (int) $entry['year']
                : null;

            $rows[] = [
                'title' => $titleText,
                'institution' => $institution,
                'year' => $year,
                'is_verified' => (bool) ($entry['is_verified'] ?? false),
                'sort_order' => $index,
            ];
        }

        if ($rows !== []) {
            $doctor->titles()->createMany($rows);
        }
    }

    /**
     * Link the doctor to active branches and health centers and initialize active facility pointers on the user.
     *
     * @param  array<string, mixed>  $data
     */
    protected function syncFacilities(Doctor $doctor, User $user, array $data, bool $isCreate): void
    {
        $previousBranchIds = $doctor->ambulatories()
            ->pluck('ambulatories.id')
            ->map(fn ($id): int => (int) $id)
            ->all();
        $previousCenterIds = $doctor->healthCenters()
            ->pluck('health_centers.id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $branchIds = [];
        if (array_key_exists('ambulatory_ids', $data) && is_array($data['ambulatory_ids'])) {
            $branchIds = $this->normalizeIds($data['ambulatory_ids']);
            $doctor->ambulatories()->sync($branchIds);
        } elseif ($isCreate || $doctor->ambulatories()->doesntExist()) {
            $branchIds = Ambulatory::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if ($branchIds !== []) {
                $doctor->ambulatories()->syncWithoutDetaching($branchIds);
            }
        } else {
            $branchIds = $previousBranchIds;
        }

        $centerIds = [];
        if (array_key_exists('health_center_ids', $data) && is_array($data['health_center_ids'])) {
            $centerIds = $this->normalizeIds($data['health_center_ids']);
            $doctor->healthCenters()->sync($centerIds);
        } elseif ($isCreate || $doctor->healthCenters()->doesntExist()) {
            $centerIds = HealthCenter::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            if ($centerIds !== []) {
                $doctor->healthCenters()->syncWithoutDetaching($centerIds);
            }
        } else {
            $centerIds = $previousCenterIds;
        }

        $masterSpecialtyIds = $this->normalizeIds(
            array_key_exists('specialty_ids', $data) && is_array($data['specialty_ids'])
                ? $data['specialty_ids']
                : $doctor->specialties()->pluck('medical_specialties.id')->all(),
        );
        $masterLookup = array_fill_keys($masterSpecialtyIds, true);
        $rawBranchSpecialties = is_array($data['branch_specialties'] ?? null)
            ? $data['branch_specialties']
            : [];

        DoctorBranchSpecialty::query()->where('doctor_id', $doctor->id)->delete();

        $now = now();
        $rows = [];
        foreach ($branchIds as $branchId) {
            $rawSpecs = $rawBranchSpecialties[$branchId] ?? $rawBranchSpecialties[(string) $branchId] ?? null;

            $assignedSpecs = is_array($rawSpecs)
                ? array_values(array_filter(
                    $this->normalizeIds($rawSpecs),
                    static fn (int $specId): bool => isset($masterLookup[$specId]),
                ))
                : [];

            if ($assignedSpecs === []) {
                $assignedSpecs = $masterSpecialtyIds;
            }

            foreach ($assignedSpecs as $specId) {
                $rows[] = [
                    'doctor_id' => $doctor->id,
                    'ambulatory_id' => $branchId,
                    'medical_specialty_id' => $specId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if ($rows !== []) {
            DoctorBranchSpecialty::query()->insert($rows);
        }

        $userUpdates = [];
        if (
            $centerIds !== []
            && ($user->active_health_center_id === null || ! in_array((int) $user->active_health_center_id, $centerIds, true))
        ) {
            $userUpdates['active_health_center_id'] = $centerIds[0];
        }

        if (
            $branchIds !== []
            && ($user->active_ambulatory_id === null || ! in_array((int) $user->active_ambulatory_id, $branchIds, true))
        ) {
            $userUpdates['active_ambulatory_id'] = $branchIds[0];
        }

        if ($userUpdates !== []) {
            $user->update($userUpdates);
        }

        $this->facilitySpecialtySync->syncForFacilities(
            array_values(array_unique(array_merge($previousBranchIds, $branchIds))),
            array_values(array_unique(array_merge($previousCenterIds, $centerIds))),
        );
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return list<int>
     */
    protected function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_map(fn ($id): int => (int) $id, $ids)));
    }
}
