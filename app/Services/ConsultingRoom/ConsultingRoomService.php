<?php

namespace App\Services\ConsultingRoom;

use App\Contracts\ConsultingRoomServiceInterface;
use App\Models\ConsultingRoom;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ConsultingRoomService implements ConsultingRoomServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ConsultingRoom>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = ConsultingRoom::query()->withCount('schedules');

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('floor', 'like', "%{$search}%")
                    ->orWhere('wing', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $perPage = (int) ($filters['per_page'] ?? 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        return $query
            ->orderBy('code')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): ConsultingRoom
    {
        return DB::transaction(function () use ($data): ConsultingRoom {
            return ConsultingRoom::query()->create([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'floor' => isset($data['floor']) && trim((string) $data['floor']) !== '' ? trim((string) $data['floor']) : null,
                'wing' => isset($data['wing']) && trim((string) $data['wing']) !== '' ? trim((string) $data['wing']) : null,
                'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ConsultingRoom $item, array $data): ConsultingRoom
    {
        return DB::transaction(function () use ($item, $data): ConsultingRoom {
            $item->update([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'floor' => isset($data['floor']) && trim((string) $data['floor']) !== '' ? trim((string) $data['floor']) : null,
                'wing' => isset($data['wing']) && trim((string) $data['wing']) !== '' ? trim((string) $data['wing']) : null,
                'description' => isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $item->is_active,
            ]);

            return $item->refresh();
        });
    }

    public function toggleActive(ConsultingRoom $item): ConsultingRoom
    {
        return DB::transaction(function () use ($item): ConsultingRoom {
            $item->update([
                'is_active' => ! $item->is_active,
            ]);

            return $item->refresh();
        });
    }

    public function destroy(ConsultingRoom $item): bool
    {
        return DB::transaction(fn (): bool => (bool) $item->delete());
    }
}
