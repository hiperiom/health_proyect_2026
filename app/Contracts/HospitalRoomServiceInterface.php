<?php

namespace App\Contracts;

use App\Enums\RoomOccupancyStatus;
use App\Models\HospitalRoom;
use Illuminate\Pagination\LengthAwarePaginator;

interface HospitalRoomServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, HospitalRoom>
     */
    public function getList(array $filters): LengthAwarePaginator;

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
    public function getSummaryStats(): array;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): HospitalRoom;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(HospitalRoom $item, array $data): HospitalRoom;

    public function toggleActive(HospitalRoom $item): HospitalRoom;

    public function updateOccupancyStatus(HospitalRoom $item, RoomOccupancyStatus $status): HospitalRoom;

    public function destroy(HospitalRoom $item): bool;
}
