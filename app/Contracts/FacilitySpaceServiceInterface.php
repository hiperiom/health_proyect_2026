<?php

namespace App\Contracts;

use App\Enums\SpaceOperationalStatus;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;

interface FacilitySpaceServiceInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function storeForFloor(BranchFloor $floor, array $data): FacilitySpace;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(FacilitySpace $space, array $data): FacilitySpace;

    public function toggleActive(FacilitySpace $space): FacilitySpace;

    public function updateOperationalStatus(FacilitySpace $space, SpaceOperationalStatus $status): FacilitySpace;

    public function destroy(FacilitySpace $space): bool;
}
