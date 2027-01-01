<?php

namespace App\Contracts;

use App\Models\User;

/**
 * @phpstan-import-type PatientRelativeSummary from PatientRelativeServiceInterface
 * @phpstan-import-type PatientDashboardPromotion from PatientPromotionServiceInterface
 */
interface PatientDashboardQueryServiceInterface
{
    /**
     * Retrieve real patient dashboard data (appointments, document count, and relatives summary)
     * scoped strictly to the authenticated patient and managed dependents.
     *
     * @return array{
     *     documentsCount: int,
     *     relativesCount: int,
     *     relativesSummary: PatientRelativeSummary,
     *     eligibleBeneficiaries: list<array<string, mixed>>,
     *     bookingPenalty: array{isPenalized: bool, penaltyUntil: string|null, penaltyUntilFormatted: string|null},
     *     appointments: list<array{
     *         id: string,
     *         bookingId: int,
     *         code: string,
     *         modality: 'video'|'presencial'|'laboratorio',
     *         status: 'scheduled'|'completed',
     *         rawStatus: string,
     *         statusLabel: string,
     *         statusTone: string,
     *         isForRelative: bool,
     *         beneficiaryUserId: int,
     *         beneficiaryName: string|null,
     *         beneficiaryRelationship: string|null,
     *         sequenceNumber: int,
     *         parentBookingId: int|null,
     *         canCancelOrReschedule: bool,
     *         modifyBlockedReason: string|null,
     *         cancelUrl: string,
     *         rescheduleOptionsUrl: string,
     *         rescheduleUrl: string,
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
     *         branchOpeningTimeLabel: string|null,
     *         branchClosingTimeLabel: string|null,
     *         address: string|null,
     *         googleMapsUrl: string|null,
     *         consultationReason: string|null,
     *         labExamsCount: int,
     *         documentsCount: int,
     *         preparationNotice: string|null,
     *         instructions: list<string>,
     *         rating: int|null,
     *         ratingComment: string
     *     }>,
     *     promotions: list<PatientDashboardPromotion>
     * }
     */
    public function getPatientDashboardData(User $user): array;
}
