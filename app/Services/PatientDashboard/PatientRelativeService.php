<?php

declare(strict_types=1);

namespace App\Services\PatientDashboard;

use App\Contracts\PatientRelativeServiceInterface;
use App\Enums\FamilyRelationshipType;
use App\Enums\UserStatus;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\UserCreatedTemporaryPassword;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PatientRelativeService implements PatientRelativeServiceInterface
{
    public function countForPatient(User $patient): int
    {
        return PatientRelative::query()
            ->where('user_id', $patient->id)
            ->count();
    }

    public function summaryForPatient(User $patient): array
    {
        $counts = PatientRelative::query()
            ->where('user_id', $patient->id)
            ->selectRaw('relationship_type, COUNT(*) as total')
            ->groupBy('relationship_type')
            ->pluck('total', 'relationship_type');

        $fatherCount = (int) ($counts[FamilyRelationshipType::Father->value] ?? 0);
        $motherCount = (int) ($counts[FamilyRelationshipType::Mother->value] ?? 0);
        $childrenCount = (int) ($counts[FamilyRelationshipType::Child->value] ?? 0);

        return [
            'total' => $fatherCount + $motherCount + $childrenCount,
            'hasFather' => $fatherCount > 0,
            'hasMother' => $motherCount > 0,
            'childrenCount' => $childrenCount,
        ];
    }

    public function listForPatient(User $patient): array
    {
        $records = PatientRelative::query()
            ->where('user_id', $patient->id)
            ->with([
                'relative:id,name,email',
                'relative.usersProfile:id,user_id,first_name,last_name,nacionality,dni,birth_date,gender,phone_mobile,phone_landline,state_id,municipality_id,address,photo_path',
                'relative.usersProfile.state:id,name',
                'relative.usersProfile.municipality:id,name',
            ])
            ->get();

        return array_values(
            $records
                ->sort(function (PatientRelative $left, PatientRelative $right): int {
                    $orderComparison = $left->relationship_type->sortOrder() <=> $right->relationship_type->sortOrder();

                    if ($orderComparison !== 0) {
                        return $orderComparison;
                    }

                    return $left->id <=> $right->id;
                })
                ->map(fn (PatientRelative $record): array => $this->mapRecordToItem($record))
                ->values()
                ->all()
        );
    }

    public function buildFamilyTree(User $patient): array
    {
        $patient->loadMissing([
            'usersProfile:id,user_id,first_name,last_name,nacionality,dni,birth_date,gender,phone_mobile,photo_path',
        ]);

        $selfProfile = $patient->usersProfile->first();
        $selfFullName = $this->resolveFullName($patient, $selfProfile);

        $selfNode = [
            'relativeId' => null,
            'userId' => $patient->id,
            'role' => 'self',
            'roleLabel' => 'Tú (Titular)',
            'fullName' => $selfFullName,
            'initials' => $this->buildInitials($selfFullName),
            'formattedDni' => $this->formatDni($selfProfile),
            'birthDate' => $selfProfile?->birth_date?->format('Y-m-d'),
            'age' => $this->calculateAge($selfProfile),
            'genderLabel' => $selfProfile?->gender?->label(),
            'phoneMobile' => $selfProfile?->phone_mobile,
            'email' => $patient->email,
            'photoUrl' => $selfProfile?->photo_url,
        ];

        $relatives = $this->listForPatient($patient);
        $father = null;
        $mother = null;
        $children = [];

        foreach ($relatives as $item) {
            if ($item['relationshipType'] === FamilyRelationshipType::Father->value && $father === null) {
                $father = $this->itemToTreeNode($item, 'father');

                continue;
            }

            if ($item['relationshipType'] === FamilyRelationshipType::Mother->value && $mother === null) {
                $mother = $this->itemToTreeNode($item, 'mother');

                continue;
            }

            if ($item['relationshipType'] === FamilyRelationshipType::Child->value) {
                $children[] = $this->itemToTreeNode($item, 'child');
            }
        }

        return [
            'self' => $selfNode,
            'parents' => [
                'father' => $father,
                'mother' => $mother,
            ],
            'children' => $children,
            'summary' => [
                'total' => count($relatives),
                'hasFather' => $father !== null,
                'hasMother' => $mother !== null,
                'childrenCount' => count($children),
            ],
        ];
    }

    public function registerRelative(User $patient, array $data): array
    {
        $normalized = $this->normalizeRegistrationData($data);
        $temporaryPassword = Str::password(16);

        /** @var array{relative: PatientRelative, user: User} $created */
        $created = DB::transaction(function () use ($patient, $normalized, $temporaryPassword): array {
            $role = Role::query()->firstOrCreate(
                ['slug' => 'paciente'],
                ['name' => 'Paciente']
            );

            $relativeUser = User::query()->create([
                'name' => trim($normalized['first_name'].' '.$normalized['last_name']),
                'email' => $normalized['email'],
                'status' => UserStatus::Active,
                'password' => $temporaryPassword,
                'password_updated' => false,
                'active_role_id' => $role->id,
            ]);

            $relativeUser->roles()->sync([$role->id]);

            UsersProfile::query()->create([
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
                'user_id' => $relativeUser->id,
                'created_by_user_id' => $patient->id,
            ]);

            $relative = PatientRelative::query()->create([
                'user_id' => $patient->id,
                'relative_user_id' => $relativeUser->id,
                'relationship_type' => $normalized['relationship_type'],
            ]);

            return [
                'relative' => $relative,
                'user' => $relativeUser,
            ];
        });

        try {
            $created['user']->notify(new UserCreatedTemporaryPassword($temporaryPassword));
        } catch (\Throwable $exception) {
            report($exception);
        }

        return [
            'relative' => $created['relative'],
            'temporaryPassword' => $temporaryPassword,
        ];
    }

    public function unlinkRelative(User $patient, PatientRelative $relative): void
    {
        if ($relative->user_id !== $patient->id) {
            throw new AuthorizationException('No puedes desvincular familiares de otro paciente.');
        }

        $relative->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     relationship_type: string,
     *     email: string,
     *     first_name: string,
     *     last_name: string,
     *     nacionality: string,
     *     dni: string,
     *     birth_date: string,
     *     gender: string,
     *     phone_mobile: string,
     *     phone_landline: string|null,
     *     state_id: int|null,
     *     municipality_id: int|null,
     *     address: string|null
     * }
     */
    private function normalizeRegistrationData(array $data): array
    {
        $stateId = isset($data['state_id']) && $data['state_id'] !== '' ? (int) $data['state_id'] : null;
        $municipalityId = $stateId !== null && isset($data['municipality_id']) && $data['municipality_id'] !== ''
            ? (int) $data['municipality_id']
            : null;

        $phoneLandline = isset($data['phone_landline']) ? trim((string) $data['phone_landline']) : '';
        $address = isset($data['address']) ? trim((string) $data['address']) : '';

        return [
            'relationship_type' => (string) $data['relationship_type'],
            'email' => trim((string) $data['email']),
            'first_name' => trim((string) $data['first_name']),
            'last_name' => trim((string) $data['last_name']),
            'nacionality' => (string) $data['nacionality'],
            'dni' => trim((string) $data['dni']),
            'birth_date' => (string) $data['birth_date'],
            'gender' => (string) $data['gender'],
            'phone_mobile' => trim((string) $data['phone_mobile']),
            'phone_landline' => $phoneLandline !== '' ? $phoneLandline : null,
            'state_id' => $stateId,
            'municipality_id' => $municipalityId,
            'address' => $address !== '' ? $address : null,
        ];
    }

    /**
     * @return array{
     *     id: int,
     *     relativeUserId: int,
     *     relationshipType: 'padre'|'madre'|'hijo',
     *     relationshipLabel: string,
     *     generation: int,
     *     fullName: string,
     *     firstName: string,
     *     lastName: string,
     *     initials: string,
     *     nacionality: string|null,
     *     dni: string|null,
     *     formattedDni: string|null,
     *     birthDate: string|null,
     *     age: int|null,
     *     gender: string|null,
     *     genderLabel: string|null,
     *     email: string,
     *     phoneMobile: string|null,
     *     phoneLandline: string|null,
     *     stateId: int|null,
     *     stateName: string|null,
     *     municipalityId: int|null,
     *     municipalityName: string|null,
     *     address: string|null,
     *     photoUrl: string|null,
     *     createdAt: string|null
     * }
     */
    private function mapRecordToItem(PatientRelative $record): array
    {
        $relativeUser = $record->relative;
        $profile = $relativeUser->usersProfile->first();
        $fullName = $this->resolveFullName($relativeUser, $profile);

        /** @var 'padre'|'madre'|'hijo' $relationshipValue */
        $relationshipValue = $record->relationship_type->value;

        return [
            'id' => $record->id,
            'relativeUserId' => $relativeUser->id,
            'relationshipType' => $relationshipValue,
            'relationshipLabel' => $record->relationship_type->label(),
            'generation' => $record->relationship_type->generation(),
            'fullName' => $fullName,
            'firstName' => $profile !== null ? $profile->first_name : $relativeUser->name,
            'lastName' => $profile !== null ? $profile->last_name : '',
            'initials' => $this->buildInitials($fullName),
            'nacionality' => $profile?->nacionality?->value,
            'dni' => $profile?->dni,
            'formattedDni' => $this->formatDni($profile),
            'birthDate' => $profile?->birth_date?->format('Y-m-d'),
            'age' => $this->calculateAge($profile),
            'gender' => $profile?->gender?->value,
            'genderLabel' => $profile?->gender?->label(),
            'email' => $relativeUser->email,
            'phoneMobile' => $profile?->phone_mobile,
            'phoneLandline' => $profile?->phone_landline,
            'stateId' => $profile !== null && $profile->state_id !== null ? (int) $profile->state_id : null,
            'stateName' => $profile?->state?->name,
            'municipalityId' => $profile !== null && $profile->municipality_id !== null ? (int) $profile->municipality_id : null,
            'municipalityName' => $profile?->municipality?->name,
            'address' => $profile?->address,
            'photoUrl' => $profile?->photo_url,
            'createdAt' => $record->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array{
     *     id: int,
     *     relativeUserId: int,
     *     relationshipType: 'padre'|'madre'|'hijo',
     *     relationshipLabel: string,
     *     generation: int,
     *     fullName: string,
     *     firstName: string,
     *     lastName: string,
     *     initials: string,
     *     nacionality: string|null,
     *     dni: string|null,
     *     formattedDni: string|null,
     *     birthDate: string|null,
     *     age: int|null,
     *     gender: string|null,
     *     genderLabel: string|null,
     *     email: string,
     *     phoneMobile: string|null,
     *     phoneLandline: string|null,
     *     stateId: int|null,
     *     stateName: string|null,
     *     municipalityId: int|null,
     *     municipalityName: string|null,
     *     address: string|null,
     *     photoUrl: string|null,
     *     createdAt: string|null
     * }  $item
     * @param  'father'|'mother'|'child'  $role
     * @return array{
     *     relativeId: int|null,
     *     userId: int,
     *     role: 'father'|'mother'|'self'|'child',
     *     roleLabel: string,
     *     fullName: string,
     *     initials: string,
     *     formattedDni: string|null,
     *     birthDate: string|null,
     *     age: int|null,
     *     genderLabel: string|null,
     *     phoneMobile: string|null,
     *     email: string,
     *     photoUrl: string|null
     * }
     */
    private function itemToTreeNode(array $item, string $role): array
    {
        return [
            'relativeId' => $item['id'],
            'userId' => $item['relativeUserId'],
            'role' => $role,
            'roleLabel' => $item['relationshipLabel'],
            'fullName' => $item['fullName'],
            'initials' => $item['initials'],
            'formattedDni' => $item['formattedDni'],
            'birthDate' => $item['birthDate'],
            'age' => $item['age'],
            'genderLabel' => $item['genderLabel'],
            'phoneMobile' => $item['phoneMobile'],
            'email' => $item['email'],
            'photoUrl' => $item['photoUrl'],
        ];
    }

    private function resolveFullName(User $user, ?UsersProfile $profile): string
    {
        if ($profile !== null) {
            $combined = trim($profile->first_name.' '.$profile->last_name);

            if ($combined !== '') {
                return $combined;
            }
        }

        return $user->name;
    }

    private function buildInitials(string $fullName): string
    {
        $parts = preg_split('/\s+/u', trim($fullName)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1));
            }
        }

        return $initials !== '' ? $initials : 'PA';
    }

    private function formatDni(?UsersProfile $profile): ?string
    {
        if ($profile === null || $profile->dni === null || $profile->dni === '') {
            return null;
        }

        $prefix = $profile->nacionality?->value;

        return $prefix !== null ? "{$prefix}-{$profile->dni}" : $profile->dni;
    }

    private function calculateAge(?UsersProfile $profile): ?int
    {
        if ($profile === null || $profile->birth_date === null) {
            return null;
        }

        return (int) Carbon::parse($profile->birth_date)->age;
    }
}
