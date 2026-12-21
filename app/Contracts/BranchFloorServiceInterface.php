<?php

namespace App\Contracts;

use App\Models\Ambulatory;
use App\Models\BranchFloor;

interface BranchFloorServiceInterface
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function storeForBranch(Ambulatory $branch, array $data): BranchFloor;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(BranchFloor $floor, array $data): BranchFloor;

    public function toggleActive(BranchFloor $floor): BranchFloor;

    public function destroy(BranchFloor $floor): bool;
}
