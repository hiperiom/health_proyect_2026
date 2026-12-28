<?php

namespace App\Services\PatientRegistration;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\PatientRegistrationServiceInterface;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\PatientPasswordSetupNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PatientRegistrationService implements PatientRegistrationServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    /**
     * @return array{
     *     availableNacionalities: list<array{value: string, label: string}>,
     *     availableGenders: list<array{value: string, label: string}>,
     *     availableStates: array<int, array<string, mixed>>,
     *     availableMunicipalities: array<int, array<string, mixed>>,
     *     recentPatients: list<array{
     *         id: int,
     *         fullName: string,
     *         email: string,
     *         dniFormatted: string,
     *         phoneMobile: string|null,
     *         createdAt: string|null
     *     }>
     * }
     */
    public function getFormData(User $actor): array
    {
        $recentProfiles = UsersProfile::query()
            ->with('user:id,name,email')
            ->where('created_by_user_id', $actor->id)
            ->whereHas('user.roles', static fn ($q) => $q->where('slug', 'paciente'))
            ->latest('id')
            ->limit(5)
            ->get();

        $recentPatients = $recentProfiles
            ->filter(static fn (UsersProfile $profile): bool => $profile->user !== null)
            ->map(static function (UsersProfile $profile): array {
                $user = $profile->user;
                $nac = $profile->nacionality?->value;
                $dniFormatted = $profile->dni !== ''
                    ? ($nac ? $nac.'-' : '').$profile->dni
                    : '—';

                return [
                    'id' => $user->id,
                    'fullName' => trim($profile->first_name.' '.$profile->last_name) ?: $user->name,
                    'email' => (string) ($user->email ?? ''),
                    'dniFormatted' => $dniFormatted,
                    'phoneMobile' => $profile->phone_mobile,
                    'createdAt' => $profile->created_at?->toIso8601String(),
                ];
            })
            ->values()
            ->all();

        return [
            'availableNacionalities' => $this->availableNacionalities(),
            'availableGenders' => $this->availableGenders(),
            'availableStates' => $this->geoCache->allStates(),
            'availableMunicipalities' => $this->geoCache->allMunicipalities(),
            'recentPatients' => array_values($recentPatients),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function registerPatient(array $data, User $actor, bool $requireCompleteProfile = true): User
    {
        $normalized = $this->normalizeRegistrationData($data);
        $temporaryPassword = Str::password(20);

        $user = DB::transaction(function () use ($normalized, $temporaryPassword, $actor, $requireCompleteProfile): User {
            $patientRole = Role::query()->firstOrCreate(
                ['slug' => 'paciente'],
                ['name' => 'Paciente']
            );

            $hasCompleteProfile = filled($normalized['first_name'])
                && filled($normalized['last_name'])
                && filled($normalized['nacionality'])
                && filled($normalized['dni'])
                && filled($normalized['birth_date'])
                && filled($normalized['gender'])
                && filled($normalized['phone_mobile']);

            $user = User::query()->create([
                'name' => trim($normalized['first_name'].' '.$normalized['last_name']),
                'email' => $normalized['email'],
                'password' => $temporaryPassword,
                'status' => UserStatus::Active,
                'password_updated' => false,
                'active_role_id' => $patientRole->id,
                'requires_profile_completion' => $requireCompleteProfile ? false : ! $hasCompleteProfile,
            ]);

            $user->roles()->syncWithoutDetaching([$patientRole->id]);

            UsersProfile::query()->create([
                'user_id' => $user->id,
                'created_by_user_id' => $actor->id,
                'first_name' => $normalized['first_name'],
                'last_name' => $normalized['last_name'],
                'nacionality' => $normalized['nacionality'],
                'dni' => $normalized['dni'],
                'birth_date' => $normalized['birth_date'],
                'gender' => $normalized['gender'],
                'phone_mobile' => $normalized['phone_mobile'],
                'phone_landline' => $normalized['phone_landline'],
                'state_id' => $normalized['state_id'],
                'municipality_id' => $normalized['municipality_id'],
                'address' => $normalized['address'],
            ]);

            if (filled($user->email)) {
                DB::afterCommit(static function () use ($user): void {
                    $token = Password::broker()->createToken($user);
                    $user->notify(new PatientPasswordSetupNotification($token, (string) $user->email));
                });
            }

            return $user;
        });

        return $user->load('usersProfile');
    }

    public function emailExists(string $email): bool
    {
        $normalized = Str::lower(trim($email));

        if ($normalized === '') {
            return false;
        }

        return User::query()
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->exists();
    }

    public function dniExists(string $dni): bool
    {
        $trimmed = trim($dni);

        if ($trimmed === '') {
            return false;
        }

        return UsersProfile::query()
            ->where('dni', $trimmed)
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     email: string,
     *     first_name: string,
     *     last_name: string,
     *     nacionality: string,
     *     dni: string,
     *     birth_date: string|null,
     *     gender: string|null,
     *     phone_mobile: string|null,
     *     phone_landline: string|null,
     *     state_id: int|null,
     *     municipality_id: int|null,
     *     address: string|null
     * }
     */
    private function normalizeRegistrationData(array $data): array
    {
        $stateId = isset($data['state_id']) && $data['state_id'] !== ''
            ? (int) $data['state_id']
            : null;
        $municipalityId = $stateId !== null && isset($data['municipality_id']) && $data['municipality_id'] !== ''
            ? (int) $data['municipality_id']
            : null;

        return [
            'email' => Str::lower(trim((string) ($data['email'] ?? ''))),
            'first_name' => trim((string) ($data['first_name'] ?? '')),
            'last_name' => trim((string) ($data['last_name'] ?? '')),
            'nacionality' => trim((string) ($data['nacionality'] ?? 'V')) ?: 'V',
            'dni' => trim((string) ($data['dni'] ?? '')),
            'birth_date' => isset($data['birth_date']) && trim((string) $data['birth_date']) !== ''
                ? trim((string) $data['birth_date'])
                : null,
            'gender' => isset($data['gender']) && trim((string) $data['gender']) !== ''
                ? trim((string) $data['gender'])
                : null,
            'phone_mobile' => isset($data['phone_mobile']) && trim((string) $data['phone_mobile']) !== ''
                ? trim((string) $data['phone_mobile'])
                : null,
            'phone_landline' => isset($data['phone_landline']) && trim((string) $data['phone_landline']) !== ''
                ? trim((string) $data['phone_landline'])
                : null,
            'state_id' => $stateId,
            'municipality_id' => $municipalityId,
            'address' => isset($data['address']) && trim((string) $data['address']) !== ''
                ? trim((string) $data['address'])
                : null,
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableNacionalities(): array
    {
        return array_map(
            static fn (Nacionality $nacionality): array => [
                'value' => $nacionality->value,
                'label' => $nacionality->label(),
            ],
            Nacionality::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableGenders(): array
    {
        return array_map(
            static fn (Gender $gender): array => [
                'value' => $gender->value,
                'label' => $gender->label(),
            ],
            Gender::cases(),
        );
    }
}
