<?php

namespace App\Contracts;

use App\Models\EmergencyCare;
use App\Models\User;

interface EmergencyCareServiceInterface
{
    /**
     * Build paginated emergency care events, KPIs, and selector catalogs for the index view.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getIndexPayload(array $filters, User $actor): array;

    /**
     * Search existing patient users by DNI, name, or email.
     *
     * @return list<array{
     *     id: int,
     *     name: string,
     *     email: string,
     *     dniFormatted: string|null,
     *     phoneMobile: string|null,
     *     mrn: string|null
     * }>
     */
    public function lookupPatients(string $query): array;

    /**
     * Register a new emergency care event, resolving patient identification mode,
     * assigning clinical team, and automatically linking a MedicalRecord + Emergency ClinicalEpisode
     * when the patient has a user account.
     *
     * @param  array<string, mixed>  $payload
     */
    public function store(array $payload, User $actor): EmergencyCare;

    /**
     * Update an existing emergency care event, syncing team and linked clinical episode status.
     *
     * @param  array<string, mixed>  $payload
     */
    public function update(EmergencyCare $emergencyCare, array $payload, User $actor): EmergencyCare;

    /**
     * Link an unidentified (NN) emergency care event to an existing or newly registered patient,
     * creating the corresponding MedicalRecord + Emergency ClinicalEpisode automatically.
     *
     * @param  array<string, mixed>  $payload
     */
    public function linkPatient(EmergencyCare $emergencyCare, array $payload, User $actor): EmergencyCare;

    /**
     * Soft-delete an emergency care event.
     */
    public function destroy(EmergencyCare $emergencyCare): void;
}
