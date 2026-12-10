<?php

namespace App\Services\HospitalRoom;

use App\Contracts\HospitalRoomServiceInterface;
use App\Enums\HospitalFloor;
use App\Enums\HospitalRoomType;
use App\Enums\RoomOccupancyStatus;
use App\Models\HospitalRoom;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class HospitalRoomService implements HospitalRoomServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, HospitalRoom>
     */
    public function getList(array $filters): LengthAwarePaginator
    {
        $query = HospitalRoom::query();

        if (! empty($filters['search'])) {
            $search = trim((string) $filters['search']);
            $query->where(function ($builder) use ($search): void {
                $builder
                    ->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('floor', 'like', "%{$search}%")
                    ->orWhere('wing', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['floor']) && $filters['floor'] !== 'all') {
            $floor = (string) $filters['floor'];
            $allowedFloors = array_map(static fn (HospitalFloor $f): string => $f->value, HospitalFloor::cases());
            if (in_array($floor, $allowedFloors, true)) {
                $query->where('floor', $floor);
            }
        }

        if (! empty($filters['room_type']) && $filters['room_type'] !== 'all') {
            $type = (string) $filters['room_type'];
            $allowedTypes = array_map(static fn (HospitalRoomType $t): string => $t->value, HospitalRoomType::cases());
            if (in_array($type, $allowedTypes, true)) {
                $query->where('room_type', $type);
            }
        }

        if (! empty($filters['occupancy_status']) && $filters['occupancy_status'] !== 'all') {
            $occ = (string) $filters['occupancy_status'];
            $allowedOcc = array_map(static fn (RoomOccupancyStatus $s): string => $s->value, RoomOccupancyStatus::cases());
            if (in_array($occ, $allowedOcc, true)) {
                $query->where('occupancy_status', $occ);
            }
        }

        $status = (string) ($filters['status'] ?? 'all');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $perPage = (int) ($filters['per_page'] ?? 50);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 50;
        }

        return $query
            ->orderByRaw("CASE floor
                WHEN 'Planta Baja' THEN 0
                WHEN 'Piso 1' THEN 1
                WHEN 'Piso 2' THEN 2
                WHEN 'Piso 3' THEN 3
                WHEN 'Piso 4' THEN 4
                WHEN 'Piso 5' THEN 5
                ELSE 99 END")
            ->orderBy('code')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array{
     *     totalRooms: int,
     *     totalBeds: int,
     *     availableRooms: int,
     *     occupiedRooms: int,
     *     cleaningOrMaintenanceRooms: int,
     *     floorCounts: array<string, int>,
     * }
     */
    public function getSummaryStats(): array
    {
        $rows = HospitalRoom::query()
            ->where('is_active', true)
            ->get(['floor', 'bed_capacity', 'occupancy_status']);

        $floorCounts = [];
        foreach (HospitalFloor::cases() as $floor) {
            $floorCounts[$floor->value] = 0;
        }

        $totalBeds = 0;
        $available = 0;
        $occupied = 0;
        $cleaningOrMaint = 0;

        foreach ($rows as $row) {
            $floorVal = $row->floor->value;
            $floorCounts[$floorVal] = ($floorCounts[$floorVal] ?? 0) + 1;
            $totalBeds += (int) $row->bed_capacity;

            if ($row->occupancy_status === RoomOccupancyStatus::Available) {
                $available++;
            } elseif (in_array($row->occupancy_status, [RoomOccupancyStatus::Occupied, RoomOccupancyStatus::Reserved], true)) {
                $occupied++;
            } else {
                $cleaningOrMaint++;
            }
        }

        return [
            'totalRooms' => $rows->count(),
            'totalBeds' => $totalBeds,
            'availableRooms' => $available,
            'occupiedRooms' => $occupied,
            'cleaningOrMaintenanceRooms' => $cleaningOrMaint,
            'floorCounts' => $floorCounts,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): HospitalRoom
    {
        return DB::transaction(function () use ($data): HospitalRoom {
            return HospitalRoom::query()->create($this->normalizePayload($data));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(HospitalRoom $item, array $data): HospitalRoom
    {
        return DB::transaction(function () use ($item, $data): HospitalRoom {
            $item->update($this->normalizePayload($data, $item));

            return $item->refresh();
        });
    }

    public function toggleActive(HospitalRoom $item): HospitalRoom
    {
        return DB::transaction(function () use ($item): HospitalRoom {
            $item->update(['is_active' => ! $item->is_active]);

            return $item->refresh();
        });
    }

    public function updateOccupancyStatus(HospitalRoom $item, RoomOccupancyStatus $status): HospitalRoom
    {
        return DB::transaction(function () use ($item, $status): HospitalRoom {
            $item->update(['occupancy_status' => $status->value]);

            return $item->refresh();
        });
    }

    public function destroy(HospitalRoom $item): bool
    {
        return DB::transaction(fn (): bool => (bool) $item->delete());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizePayload(array $data, ?HospitalRoom $existing = null): array
    {
        return [
            'code' => strtoupper(trim((string) $data['code'])),
            'name' => trim((string) $data['name']),
            'floor' => (string) $data['floor'],
            'wing' => isset($data['wing']) && trim((string) $data['wing']) !== '' ? trim((string) $data['wing']) : null,
            'room_type' => (string) $data['room_type'],
            'bed_capacity' => (int) ($data['bed_capacity'] ?? 1),
            'gender_policy' => (string) ($data['gender_policy'] ?? 'any'),
            'occupancy_status' => (string) ($data['occupancy_status'] ?? 'available'),
            'isolation_type' => (string) ($data['isolation_type'] ?? 'none'),
            'has_oxygen' => (bool) ($data['has_oxygen'] ?? false),
            'has_suction' => (bool) ($data['has_suction'] ?? false),
            'has_monitor' => (bool) ($data['has_monitor'] ?? false),
            'has_private_bathroom' => (bool) ($data['has_private_bathroom'] ?? false),
            'has_companion_bed' => (bool) ($data['has_companion_bed'] ?? false),
            'has_nurse_call' => (bool) ($data['has_nurse_call'] ?? false),
            'has_air_conditioning' => (bool) ($data['has_air_conditioning'] ?? false),
            'daily_rate' => isset($data['daily_rate']) && $data['daily_rate'] !== '' && $data['daily_rate'] !== null
                ? round((float) $data['daily_rate'], 2)
                : null,
            'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
            'is_active' => array_key_exists('is_active', $data)
                ? (bool) $data['is_active']
                : ($existing?->is_active ?? true),
        ];
    }
}
