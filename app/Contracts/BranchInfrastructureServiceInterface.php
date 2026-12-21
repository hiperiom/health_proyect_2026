<?php

namespace App\Contracts;

use App\Models\Ambulatory;
use App\Models\HealthCenter;
use Illuminate\Http\UploadedFile;

interface BranchInfrastructureServiceInterface
{
    /**
     * Create a branch inside the given Health Center, automatically generating
     * Planta Baja (PB / floor_order 0) and writing the audit log atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function storeForCenter(HealthCenter $healthCenter, array $data, ?UploadedFile $image = null): Ambulatory;

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        Ambulatory $branch,
        array $data,
        ?UploadedFile $image = null,
        bool $removeImage = false,
    ): Ambulatory;

    public function toggleActive(Ambulatory $branch): Ambulatory;

    public function destroy(Ambulatory $branch): bool;
}
