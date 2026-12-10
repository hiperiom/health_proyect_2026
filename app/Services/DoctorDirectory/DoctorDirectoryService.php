<?php

namespace App\Services\DoctorDirectory;

use App\Contracts\DoctorDirectoryServiceInterface;
use App\Contracts\GeoCatalogCacheInterface;
use App\Models\Doctor;
use App\Models\MedicalSpecialty;
use Illuminate\Pagination\LengthAwarePaginator;

class DoctorDirectoryService implements DoctorDirectoryServiceInterface
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Doctor>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = Doctor::query()->with([
            'user.usersProfile.state:id,name',
            'user.usersProfile.municipality:id,name',
            'user.usersProfile.parish:id,name',
            'specialties:id,name,parent_id',
            'titles',
        ]);

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $like = "%{$search}%";

            $query->where(function ($builder) use ($like): void {
                $builder
                    ->where('license_number', 'like', $like)
                    ->orWhere('bio', 'like', $like)
                    ->orWhereHas('user', function ($userQuery) use ($like): void {
                        $userQuery
                            ->where('name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhereHas('usersProfile', function ($profileQuery) use ($like): void {
                                $profileQuery
                                    ->where('first_name', 'like', $like)
                                    ->orWhere('last_name', 'like', $like)
                                    ->orWhereHas('state', fn ($sq) => $sq->where('name', 'like', $like))
                                    ->orWhereHas('municipality', fn ($mq) => $mq->where('name', 'like', $like));
                            });
                    })
                    ->orWhereHas('specialties', fn ($specQuery) => $specQuery->where('name', 'like', $like));
            });
        }

        if (! empty($filters['specialty_id']) && is_numeric($filters['specialty_id'])) {
            $specialtyId = (int) $filters['specialty_id'];
            $query->whereHas('specialties', fn ($specQuery) => $specQuery->where('medical_specialties.id', $specialtyId));
        }

        if (! empty($filters['state_id']) && is_numeric($filters['state_id'])) {
            $stateId = (int) $filters['state_id'];
            $query->whereHas('user.usersProfile', fn ($profileQuery) => $profileQuery->where('state_id', $stateId));
        }

        if (($filters['availability'] ?? null) === 'available') {
            $query->where('is_active', true);
        } elseif (($filters['availability'] ?? null) === 'unavailable') {
            $query->where('is_active', false);
        }

        $perPage = (int) ($filters['per_page'] ?? 9);
        if (! in_array($perPage, [9, 12, 24, 48], true)) {
            $perPage = 9;
        }

        return $query
            ->orderByDesc('is_active')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return list<array{id: int, name: string, parent_id: int|null}>
     */
    public function getSpecialtyOptions(): array
    {
        return MedicalSpecialty::query()
            ->orderBy('name')
            ->get(['id', 'name', 'parent_id'])
            ->map(fn (MedicalSpecialty $specialty): array => [
                'id' => $specialty->id,
                'name' => $specialty->name,
                'parent_id' => $specialty->parent_id,
            ])
            ->all();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function getStateOptions(): array
    {
        return $this->geoCache->activeStates();
    }
}
