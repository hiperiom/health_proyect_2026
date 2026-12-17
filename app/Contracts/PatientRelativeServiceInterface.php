<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\PatientRelative;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * @phpstan-type PatientRelativeSummary array{
 *     total: int,
 *     hasFather: bool,
 *     hasMother: bool,
 *     childrenCount: int
 * }
 * @phpstan-type PatientRelativeItem array{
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
 * @phpstan-type BookingBeneficiaryOption array{
 *     userId: int,
 *     relativeId: int|null,
 *     isSelf: bool,
 *     fullName: string,
 *     initials: string,
 *     relationshipType: string,
 *     relationshipLabel: string,
 *     isMinor: bool,
 *     age: int|null,
 *     formattedDni: string|null,
 *     managementMode: string,
 *     delegationReasonLabel: string|null,
 *     activeBookingsCount: int,
 *     isPenalized: bool,
 *     penaltyUntilFormatted: string|null
 * }
 * @phpstan-type FamilyTreePersonNode array{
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
 * @phpstan-type FamilyTreePayload array{
 *     self: FamilyTreePersonNode,
 *     parents: array{
 *         father: FamilyTreePersonNode|null,
 *         mother: FamilyTreePersonNode|null
 *     },
 *     children: list<FamilyTreePersonNode>,
 *     summary: PatientRelativeSummary
 * }
 */
interface PatientRelativeServiceInterface
{
    public function countForPatient(User $patient): int;

    /**
     * @return PatientRelativeSummary
     */
    public function summaryForPatient(User $patient): array;

    /**
     * @return list<PatientRelativeItem>
     */
    public function listForPatient(User $patient): array;

    /**
     * @return FamilyTreePayload
     */
    public function buildFamilyTree(User $patient): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array{relative: PatientRelative, temporaryPassword: string|null}
     */
    public function registerRelative(
        User $patient,
        array $data,
        ?UploadedFile $supportDocument = null,
        ?string $ipAddress = null,
    ): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateDelegation(
        User $patient,
        PatientRelative $relative,
        array $data,
        ?UploadedFile $supportDocument = null,
        ?string $ipAddress = null,
    ): PatientRelative;

    /**
     * @return list<BookingBeneficiaryOption>
     */
    public function listEligibleBeneficiariesForBooking(User $patient): array;

    public function resolveAuthorizedBeneficiary(User $actor, ?int $beneficiaryUserId): User;

    public function canManageBeneficiary(User $actor, int $beneficiaryUserId): bool;

    public function unlinkRelative(User $patient, PatientRelative $relative): void;
}
