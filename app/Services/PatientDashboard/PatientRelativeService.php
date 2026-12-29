<?php

declare(strict_types=1);

namespace App\Services\PatientDashboard;

use App\Contracts\PatientRelativeServiceInterface;
use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\FamilyRelationshipType;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Enums\UserStatus;
use App\Models\AppointmentBooking;
use App\Models\PatientRelative;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use App\Notifications\AccountPasswordSetupNotification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PatientRelativeService implements PatientRelativeServiceInterface
{
    private const SUPPORT_DISK = 'local';

    public function __construct(
        protected SystemParameterServiceInterface $systemParameters,
    ) {}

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
                'relative:id,name,email,is_dependent_account,booking_penalty_until',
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

    public function registerRelative(
        User $patient,
        array $data,
        ?UploadedFile $supportDocument = null,
        ?string $ipAddress = null,
    ): array {
        $patient->loadMissing('usersProfile');
        $titularProfile = $patient->usersProfile->first();

        $normalized = $this->normalizeRegistrationData($data, $titularProfile);
        $relationship = FamilyRelationshipType::from($normalized['relationship_type']);
        $age = (int) Carbon::parse($normalized['birth_date'])->age;
        $isMinorChild = $relationship === FamilyRelationshipType::Child && $age < 18;
        $enableDelegation = ! $isMinorChild && $normalized['enable_delegation'];

        $temporaryPassword = $isMinorChild ? null : Str::password(16);
        $storedSupportMeta = null;

        if ($enableDelegation && $supportDocument !== null) {
            $storedSupportMeta = $this->storeSupportDocument($patient, $supportDocument);
        }

        try {
            /** @var array{relative: PatientRelative, user: User} $created */
            $created = DB::transaction(function () use (
                $patient,
                $normalized,
                $temporaryPassword,
                $isMinorChild,
                $enableDelegation,
                $storedSupportMeta,
                $ipAddress,
            ): array {
                $role = Role::query()->firstOrCreate(
                    ['slug' => 'paciente'],
                    ['name' => 'Paciente']
                );

                $relativeUser = User::query()->create([
                    'name' => trim($normalized['first_name'].' '.$normalized['last_name']),
                    'email' => $normalized['email'],
                    'status' => UserStatus::Active,
                    'is_dependent_account' => $isMinorChild,
                    'password' => $temporaryPassword ?? Str::password(24),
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

                $managementMode = match (true) {
                    $isMinorChild => RelativeManagementMode::MinorDependent,
                    $enableDelegation => RelativeManagementMode::DelegatedAdult,
                    default => RelativeManagementMode::LinkedOnly,
                };

                $delegationStatus = ($isMinorChild || $enableDelegation)
                    ? RelativeDelegationStatus::Active
                    : RelativeDelegationStatus::None;

                $relative = PatientRelative::query()->create([
                    'user_id' => $patient->id,
                    'relative_user_id' => $relativeUser->id,
                    'relationship_type' => $normalized['relationship_type'],
                    'management_mode' => $managementMode,
                    'delegation_status' => $delegationStatus,
                    'delegation_reason' => $enableDelegation ? $normalized['delegation_reason'] : null,
                    'delegation_notes' => $enableDelegation ? $normalized['delegation_notes'] : null,
                    'sworn_declaration_accepted_at' => $enableDelegation ? now() : null,
                    'sworn_declaration_ip' => $enableDelegation ? $ipAddress : null,
                    'support_document_path' => $storedSupportMeta['path'] ?? null,
                    'support_document_original_name' => $storedSupportMeta['original_name'] ?? null,
                    'support_document_disk' => $storedSupportMeta['disk'] ?? null,
                    'support_document_size_bytes' => $storedSupportMeta['size_bytes'] ?? null,
                ]);

                return [
                    'relative' => $relative,
                    'user' => $relativeUser,
                ];
            });
        } catch (\Throwable $exception) {
            if ($storedSupportMeta !== null) {
                Storage::disk($storedSupportMeta['disk'])->delete($storedSupportMeta['path']);
            }

            throw $exception;
        }

        $passwordSetupSent = false;

        if (! $isMinorChild && filled($created['user']->email)) {
            try {
                $token = Password::broker()->createToken($created['user']);
                $created['user']->notify(new AccountPasswordSetupNotification($token, (string) $created['user']->email));
                $passwordSetupSent = true;
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return [
            'relative' => $created['relative'],
            'passwordSetupSent' => $passwordSetupSent,
        ];
    }

    public function updateDelegation(
        User $patient,
        PatientRelative $relative,
        array $data,
        ?UploadedFile $supportDocument = null,
        ?string $ipAddress = null,
    ): PatientRelative {
        if ((int) $relative->user_id !== (int) $patient->id) {
            throw new AuthorizationException('No puedes modificar la delegación de otro paciente.');
        }

        $relative->loadMissing('relative.usersProfile');
        $profile = $relative->relative->usersProfile->first();
        $age = $this->calculateAge($profile);
        $isMinorChild = $relative->relationship_type === FamilyRelationshipType::Child && $age !== null && $age < 18;

        if ($isMinorChild) {
            return $relative;
        }

        $enable = filter_var($data['enable_delegation'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if (! $enable) {
            $relative->update([
                'management_mode' => RelativeManagementMode::LinkedOnly,
                'delegation_status' => RelativeDelegationStatus::Revoked,
                'revoked_at' => now(),
            ]);

            return $relative->refresh();
        }

        $storedSupportMeta = null;
        if ($supportDocument !== null) {
            $storedSupportMeta = $this->storeSupportDocument($patient, $supportDocument);
        }

        $oldPath = $relative->support_document_path;
        $oldDisk = $relative->support_document_disk ?: self::SUPPORT_DISK;

        $reason = isset($data['delegation_reason']) && trim((string) $data['delegation_reason']) !== ''
            ? trim((string) $data['delegation_reason'])
            : $relative->delegation_reason?->value;
        $notes = isset($data['delegation_notes']) && trim((string) $data['delegation_notes']) !== ''
            ? trim((string) $data['delegation_notes'])
            : null;

        $relative->update([
            'management_mode' => RelativeManagementMode::DelegatedAdult,
            'delegation_status' => RelativeDelegationStatus::Active,
            'delegation_reason' => $reason,
            'delegation_notes' => $notes,
            'sworn_declaration_accepted_at' => now(),
            'sworn_declaration_ip' => $ipAddress,
            'revoked_at' => null,
            ...($storedSupportMeta !== null ? [
                'support_document_path' => $storedSupportMeta['path'],
                'support_document_original_name' => $storedSupportMeta['original_name'],
                'support_document_disk' => $storedSupportMeta['disk'],
                'support_document_size_bytes' => $storedSupportMeta['size_bytes'],
            ] : []),
        ]);

        if ($storedSupportMeta !== null && $oldPath !== null && $oldPath !== '') {
            Storage::disk($oldDisk)->delete($oldPath);
        }

        return $relative->refresh();
    }

    public function listEligibleBeneficiariesForBooking(User $patient): array
    {
        $patient->loadMissing([
            'usersProfile:id,user_id,first_name,last_name,nacionality,dni,birth_date',
        ]);

        $relatives = PatientRelative::query()
            ->where('user_id', $patient->id)
            ->where('delegation_status', RelativeDelegationStatus::Active->value)
            ->whereIn('management_mode', [
                RelativeManagementMode::MinorDependent->value,
                RelativeManagementMode::DelegatedAdult->value,
            ])
            ->with([
                'relative:id,name,email,is_dependent_account,booking_penalty_until',
                'relative.usersProfile:id,user_id,first_name,last_name,nacionality,dni,birth_date',
            ])
            ->orderBy('id')
            ->get();

        $userIds = array_values(array_unique([
            $patient->id,
            ...$relatives->pluck('relative_user_id')->map(static fn ($id): int => (int) $id)->all(),
        ]));

        $activeCounts = AppointmentBooking::query()
            ->whereIn('patient_user_id', $userIds)
            ->whereIn('status', AppointmentBookingStatus::activeValues())
            ->selectRaw('patient_user_id, COUNT(*) as total')
            ->groupBy('patient_user_id')
            ->pluck('total', 'patient_user_id');

        $penaltyFeatureEnabled = $this->systemParameters->isNoShowPenaltyEnabled();

        $selfProfile = $patient->usersProfile->first();
        $selfName = $this->resolveFullName($patient, $selfProfile);
        $selfPenaltyUntil = $patient->booking_penalty_until;
        $selfPenalized = false;
        $selfPenaltyFormatted = null;

        if ($penaltyFeatureEnabled && $selfPenaltyUntil !== null && $selfPenaltyUntil->isFuture()) {
            $selfPenalized = true;
            $selfPenaltyFormatted = $selfPenaltyUntil->translatedFormat('d M Y');
        }

        $options = [[
            'userId' => $patient->id,
            'relativeId' => null,
            'isSelf' => true,
            'fullName' => $selfName,
            'initials' => $this->buildInitials($selfName),
            'relationshipType' => 'titular',
            'relationshipLabel' => 'Para mí (Titular)',
            'isMinor' => false,
            'age' => $this->calculateAge($selfProfile),
            'formattedDni' => $this->formatDni($selfProfile),
            'managementMode' => 'self',
            'delegationReasonLabel' => null,
            'activeBookingsCount' => (int) ($activeCounts[$patient->id] ?? 0),
            'isPenalized' => $selfPenalized,
            'penaltyUntilFormatted' => $selfPenaltyFormatted,
        ]];

        foreach ($relatives as $record) {
            if (! $record->canManageAppointments()) {
                continue;
            }

            $relUser = $record->relative;
            $relProfile = $relUser->usersProfile->first();
            $relName = $this->resolveFullName($relUser, $relProfile);
            $age = $this->calculateAge($relProfile);
            $isMinor = $record->management_mode === RelativeManagementMode::MinorDependent
                || ($record->relationship_type === FamilyRelationshipType::Child && $age !== null && $age < 18);
            $relPenaltyUntil = $relUser->booking_penalty_until;
            $isPenalized = false;
            $relPenaltyFormatted = null;

            if ($penaltyFeatureEnabled && $relPenaltyUntil !== null && $relPenaltyUntil->isFuture()) {
                $isPenalized = true;
                $relPenaltyFormatted = $relPenaltyUntil->translatedFormat('d M Y');
            }

            $options[] = [
                'userId' => $relUser->id,
                'relativeId' => $record->id,
                'isSelf' => false,
                'fullName' => $relName,
                'initials' => $this->buildInitials($relName),
                'relationshipType' => $record->relationship_type->value,
                'relationshipLabel' => $record->relationship_type->label(),
                'isMinor' => $isMinor,
                'age' => $age,
                'formattedDni' => $this->formatDni($relProfile),
                'managementMode' => $record->management_mode->value,
                'delegationReasonLabel' => $record->delegation_reason?->label(),
                'activeBookingsCount' => (int) ($activeCounts[$relUser->id] ?? 0),
                'isPenalized' => $isPenalized,
                'penaltyUntilFormatted' => $relPenaltyFormatted,
            ];
        }

        return $options;
    }

    public function resolveAuthorizedBeneficiary(User $actor, ?int $beneficiaryUserId): User
    {
        if ($beneficiaryUserId === null || $beneficiaryUserId <= 0 || $beneficiaryUserId === (int) $actor->id) {
            return $actor;
        }

        $relative = PatientRelative::query()
            ->where('user_id', $actor->id)
            ->where('relative_user_id', $beneficiaryUserId)
            ->where('delegation_status', RelativeDelegationStatus::Active->value)
            ->whereIn('management_mode', [
                RelativeManagementMode::MinorDependent->value,
                RelativeManagementMode::DelegatedAdult->value,
            ])
            ->with('relative')
            ->first();

        if ($relative === null) {
            throw new AuthorizationException('No tienes autorización activa para gestionar citas de este usuario.');
        }

        return $relative->relative;
    }

    public function canManageBeneficiary(User $actor, int $beneficiaryUserId): bool
    {
        if ($beneficiaryUserId === (int) $actor->id) {
            return true;
        }

        return PatientRelative::query()
            ->where('user_id', $actor->id)
            ->where('relative_user_id', $beneficiaryUserId)
            ->where('delegation_status', RelativeDelegationStatus::Active->value)
            ->whereIn('management_mode', [
                RelativeManagementMode::MinorDependent->value,
                RelativeManagementMode::DelegatedAdult->value,
            ])
            ->exists();
    }

    public function unlinkRelative(User $patient, PatientRelative $relative): void
    {
        if ($relative->user_id !== $patient->id) {
            throw new AuthorizationException('No puedes desvincular familiares de otro paciente.');
        }

        if ($relative->support_document_path !== null && $relative->support_document_path !== '') {
            $disk = $relative->support_document_disk ?: self::SUPPORT_DISK;
            Storage::disk($disk)->delete($relative->support_document_path);
        }

        $relative->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{
     *     relationship_type: string,
     *     email: string|null,
     *     first_name: string,
     *     last_name: string,
     *     nacionality: string,
     *     dni: string|null,
     *     birth_date: string,
     *     gender: string,
     *     phone_mobile: string,
     *     phone_landline: string|null,
     *     state_id: int|null,
     *     municipality_id: int|null,
     *     address: string|null,
     *     enable_delegation: bool,
     *     delegation_reason: string|null,
     *     delegation_notes: string|null
     * }
     */
    private function normalizeRegistrationData(array $data, ?UsersProfile $titularProfile): array
    {
        $stateId = isset($data['state_id']) && $data['state_id'] !== '' ? (int) $data['state_id'] : $titularProfile?->state_id;
        $municipalityId = $stateId !== null && isset($data['municipality_id']) && $data['municipality_id'] !== ''
            ? (int) $data['municipality_id']
            : ($stateId === $titularProfile?->state_id ? $titularProfile?->municipality_id : null);

        $rawEmail = isset($data['email']) ? trim((string) $data['email']) : '';
        $rawDni = isset($data['dni']) ? trim((string) $data['dni']) : '';
        $rawPhone = isset($data['phone_mobile']) ? trim((string) $data['phone_mobile']) : '';
        $phoneLandline = isset($data['phone_landline']) ? trim((string) $data['phone_landline']) : '';
        $address = isset($data['address']) ? trim((string) $data['address']) : '';
        $delegationReason = isset($data['delegation_reason']) ? trim((string) $data['delegation_reason']) : '';
        $delegationNotes = isset($data['delegation_notes']) ? trim((string) $data['delegation_notes']) : '';

        return [
            'relationship_type' => (string) $data['relationship_type'],
            'email' => $rawEmail !== '' ? $rawEmail : null,
            'first_name' => trim((string) $data['first_name']),
            'last_name' => trim((string) $data['last_name']),
            'nacionality' => (string) $data['nacionality'],
            'dni' => $rawDni !== '' ? $rawDni : null,
            'birth_date' => (string) $data['birth_date'],
            'gender' => (string) $data['gender'],
            'phone_mobile' => $rawPhone !== '' ? $rawPhone : ($titularProfile !== null ? (string) ($titularProfile->phone_mobile ?? '') : ''),
            'phone_landline' => $phoneLandline !== '' ? $phoneLandline : null,
            'state_id' => $stateId !== null ? (int) $stateId : null,
            'municipality_id' => $municipalityId !== null ? (int) $municipalityId : null,
            'address' => $address !== '' ? $address : $titularProfile?->address,
            'enable_delegation' => filter_var($data['enable_delegation'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'delegation_reason' => $delegationReason !== '' ? $delegationReason : null,
            'delegation_notes' => $delegationNotes !== '' ? $delegationNotes : null,
        ];
    }

    /**
     * @return array{path: string, original_name: string, disk: string, size_bytes: int}
     */
    private function storeSupportDocument(User $patient, UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $storedName = Str::uuid()->toString().'.'.$ext;
        $directory = "relative-delegations/{$patient->id}";
        $storedPath = Storage::disk(self::SUPPORT_DISK)->putFileAs($directory, $file, $storedName);

        if ($storedPath === false) {
            throw new \RuntimeException('No se pudo guardar el documento de respaldo en disco privado.');
        }

        return [
            'path' => $storedPath,
            'original_name' => Str::limit(basename(trim($file->getClientOriginalName())), 255, ''),
            'disk' => self::SUPPORT_DISK,
            'size_bytes' => max(0, (int) $file->getSize()),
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
     *     isMinor: bool,
     *     isDependentAccount: bool,
     *     gender: string|null,
     *     genderLabel: string|null,
     *     email: string|null,
     *     phoneMobile: string|null,
     *     phoneLandline: string|null,
     *     stateId: int|null,
     *     stateName: string|null,
     *     municipalityId: int|null,
     *     municipalityName: string|null,
     *     address: string|null,
     *     photoUrl: string|null,
     *     managementMode: string,
     *     delegationStatus: string,
     *     delegationReason: string|null,
     *     delegationReasonLabel: string|null,
     *     delegationNotes: string|null,
     *     hasSupportDocument: bool,
     *     supportDocumentName: string|null,
     *     supportDocumentUrl: string|null,
     *     canManageAppointments: bool,
     *     createdAt: string|null
     * }
     */
    private function mapRecordToItem(PatientRelative $record): array
    {
        $relativeUser = $record->relative;
        $profile = $relativeUser->usersProfile->first();
        $fullName = $this->resolveFullName($relativeUser, $profile);
        $age = $this->calculateAge($profile);
        $isMinor = $record->management_mode === RelativeManagementMode::MinorDependent
            || ($record->relationship_type === FamilyRelationshipType::Child && $age !== null && $age < 18);
        $hasSupportDoc = $record->support_document_path !== null && $record->support_document_path !== '';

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
            'age' => $age,
            'isMinor' => $isMinor,
            'isDependentAccount' => (bool) $relativeUser->is_dependent_account,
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
            'managementMode' => $record->management_mode->value,
            'delegationStatus' => $record->delegation_status->value,
            'delegationReason' => $record->delegation_reason?->value,
            'delegationReasonLabel' => $record->delegation_reason?->label(),
            'delegationNotes' => $record->delegation_notes,
            'hasSupportDocument' => $hasSupportDoc,
            'supportDocumentName' => $record->support_document_original_name,
            'supportDocumentUrl' => $hasSupportDoc
                ? route('patient-dashboard.relatives.support-document.show', $record)
                : null,
            'canManageAppointments' => $record->canManageAppointments(),
            'createdAt' => $record->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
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
     *     email: string|null,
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
