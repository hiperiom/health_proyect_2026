<?php

namespace App\Services\Doctor;

use App\Models\Ambulatory;
use App\Models\HealthCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FacilitySpecialtySyncService
{
    /**
     * Recalculate derived specialties for the given branches and health centers
     * from their active assigned doctors.
     *
     * @param  array<int, int|string|null>  $ambulatoryIds
     * @param  array<int, int|string|null>  $healthCenterIds
     */
    public function syncForFacilities(array $ambulatoryIds = [], array $healthCenterIds = []): void
    {
        if (
            ! Schema::hasTable('doctor_ambulatory_specialty')
            || ! Schema::hasTable('ambulatory_medical_specialty')
            || ! Schema::hasTable('health_center_medical_specialty')
        ) {
            return;
        }

        $normalizedBranchIds = $this->normalizeIds($ambulatoryIds);
        $normalizedCenterIds = $this->normalizeIds($healthCenterIds);

        if ($normalizedBranchIds !== []) {
            $parentCenterIds = Ambulatory::withTrashed()
                ->whereIn('id', $normalizedBranchIds)
                ->whereNotNull('health_center_id')
                ->pluck('health_center_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            $normalizedCenterIds = $this->normalizeIds(array_merge($normalizedCenterIds, $parentCenterIds));
        }

        foreach ($normalizedBranchIds as $branchId) {
            $this->syncBranch($branchId);
        }

        foreach ($normalizedCenterIds as $centerId) {
            $this->syncHealthCenter($centerId);
        }
    }

    public function syncAll(): void
    {
        if (! Schema::hasTable('ambulatories') || ! Schema::hasTable('health_centers')) {
            return;
        }

        $branchIds = Ambulatory::query()->pluck('id')->all();
        $centerIds = HealthCenter::query()->pluck('id')->all();

        $this->syncForFacilities($branchIds, $centerIds);
    }

    protected function syncBranch(int $branchId): void
    {
        $branch = Ambulatory::withTrashed()->find($branchId);

        if ($branch === null) {
            return;
        }

        if ($branch->trashed() || ! $branch->is_active) {
            $branch->medicalSpecialties()->sync([]);

            return;
        }

        $specialtyIds = DB::table('doctor_ambulatory_specialty as das')
            ->join('doctors as d', 'd.id', '=', 'das.doctor_id')
            ->join('ambulatory_doctor as ad', function ($join): void {
                $join->on('ad.doctor_id', '=', 'das.doctor_id')
                    ->on('ad.ambulatory_id', '=', 'das.ambulatory_id');
            })
            ->join('medical_specialties as ms', 'ms.id', '=', 'das.medical_specialty_id')
            ->where('das.ambulatory_id', $branchId)
            ->where('d.is_active', true)
            ->whereNull('d.deleted_at')
            ->where('ms.is_active', true)
            ->whereNull('ms.deleted_at')
            ->when(
                $branch->health_center_id !== null && Schema::hasTable('health_center_doctor'),
                function ($query) use ($branch): void {
                    $query->join('health_center_doctor as hcd', function ($join) use ($branch): void {
                        $join->on('hcd.doctor_id', '=', 'das.doctor_id')
                            ->where('hcd.health_center_id', '=', (int) $branch->health_center_id);
                    });
                },
            )
            ->distinct()
            ->pluck('das.medical_specialty_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $branch->medicalSpecialties()->sync($specialtyIds);
    }

    protected function syncHealthCenter(int $centerId): void
    {
        $center = HealthCenter::withTrashed()->find($centerId);

        if ($center === null) {
            return;
        }

        if ($center->trashed() || ! $center->is_active) {
            $center->medicalSpecialties()->sync([]);

            return;
        }

        $specialtyIds = DB::table('ambulatory_medical_specialty as ams')
            ->join('ambulatories as a', 'a.id', '=', 'ams.ambulatory_id')
            ->join('medical_specialties as ms', 'ms.id', '=', 'ams.medical_specialty_id')
            ->where('a.health_center_id', $centerId)
            ->where('a.is_active', true)
            ->whereNull('a.deleted_at')
            ->where('ms.is_active', true)
            ->whereNull('ms.deleted_at')
            ->distinct()
            ->pluck('ams.medical_specialty_id')
            ->map(static fn ($id): int => (int) $id)
            ->values()
            ->all();

        $center->medicalSpecialties()->sync($specialtyIds);
    }

    /**
     * @param  array<int, int|string|null>  $ids
     * @return list<int>
     */
    protected function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn ($id): int => is_numeric($id) ? (int) $id : 0, $ids),
            static fn (int $id): bool => $id > 0,
        )));
    }
}
