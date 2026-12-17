<?php

namespace App\Contracts;

use App\Models\PatientPromotion;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @phpstan-type PatientDashboardPromotion array{
 *     id: int,
 *     title: string,
 *     description: string,
 *     badgeLabel: string,
 *     icon: string,
 *     ctaLabel: string,
 *     ctaVariant: 'primary'|'outline',
 *     appointmentModality: string|null,
 *     terms: string|null,
 *     startsAt: string|null,
 *     endsAt: string|null,
 *     isFeatured: bool
 * }
 */
interface PatientPromotionServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, PatientPromotion>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * Retrieve active and currently valid promotions for the Patient Dashboard.
     *
     * @return list<PatientDashboardPromotion>
     */
    public function getActiveForPatientDashboard(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data, ?User $actor = null): PatientPromotion;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(PatientPromotion $promotion, array $data): PatientPromotion;

    public function toggleActive(PatientPromotion $promotion): PatientPromotion;

    public function destroy(PatientPromotion $promotion): void;
}
