<?php

namespace App\Contracts;

use App\Models\User;

interface PatientRegistrationServiceInterface
{
    /**
     * Build catalog options and recent registrations needed by the internal patient registration screen.
     *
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
    public function getFormData(User $actor): array;

    /**
     * Register a new patient account internally with a random temporary password
     * and dispatch the password-setup link email after commit.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerPatient(array $data, User $actor, bool $requireCompleteProfile = true): User;

    /**
     * Check whether an email address is already registered in users.
     */
    public function emailExists(string $email): bool;

    /**
     * Check whether a DNI is already registered in users_profiles.
     */
    public function dniExists(string $dni): bool;
}
