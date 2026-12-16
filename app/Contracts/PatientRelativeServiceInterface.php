<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\PatientRelative;
use App\Models\User;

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
 *     email: string,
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
     * @return array{relative: PatientRelative, temporaryPassword: string}
     */
    public function registerRelative(User $patient, array $data): array;

    public function unlinkRelative(User $patient, PatientRelative $relative): void;
}
