<?php

namespace App\Contracts;

use App\Models\ConsultingRoom;
use Illuminate\Pagination\LengthAwarePaginator;

interface ConsultingRoomServiceInterface
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, ConsultingRoom>
     */
    public function getList(array $filters): LengthAwarePaginator;

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): ConsultingRoom;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(ConsultingRoom $item, array $data): ConsultingRoom;

    public function toggleActive(ConsultingRoom $item): ConsultingRoom;

    public function destroy(ConsultingRoom $item): bool;
}
