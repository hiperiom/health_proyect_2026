<?php

namespace App\Contracts;

use App\Models\User;

/**
 * @phpstan-import-type PatientRelativeSummary from PatientRelativeServiceInterface
 */
interface PatientDashboardQueryServiceInterface
{
    /**
     * Retrieve real patient dashboard data (appointments, document count, and relatives summary)
     * scoped strictly to the authenticated patient.
     *
     * @return array{
     *     documentsCount: int,
     *     relativesCount: int,
     *     relativesSummary: PatientRelativeSummary,
     *     appointments: list<array{
     *         id: string,
     *         bookingId: int,
     *         code: string,
     *         modality: 'video'|'presencial'|'laboratorio',
     *         status: 'scheduled'|'completed',
     *         rawStatus: string,
     *         badgeLabel: string,
     *         title: string,
     *         provider: string,
     *         providerRole: string|null,
     *         providerPhoto: string|null,
     *         dateTime: string,
     *         appointmentDate: string|null,
     *         appointmentTime: string|null,
     *         queueNumber: int|null,
     *         location: string|null,
     *         address: string|null,
     *         googleMapsUrl: string|null,
     *         consultationReason: string|null,
     *         labExamsCount: int,
     *         documentsCount: int,
     *         preparationNotice: string|null,
     *         instructions: list<string>,
     *         rating: int|null,
     *         ratingComment: string
     *     }>
     * }
     */
    public function getPatientDashboardData(User $user): array;
}
