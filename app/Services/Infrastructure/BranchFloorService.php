<?php

namespace App\Services\Infrastructure;

use App\Actions\Infrastructure\ToggleInfrastructureActiveAction;
use App\Contracts\BranchFloorServiceInterface;
use App\Models\Ambulatory;
use App\Models\BranchFloor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BranchFloorService implements BranchFloorServiceInterface
{
    public function __construct(
        protected ToggleInfrastructureActiveAction $toggleActiveAction,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function storeForBranch(Ambulatory $branch, array $data): BranchFloor
    {
        return DB::transaction(function () use ($branch, $data): BranchFloor {
            $order = (int) ($data['floor_order'] ?? 1);

            return BranchFloor::query()->create([
                'ambulatory_id' => $branch->id,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'floor_order' => $order,
                'is_ground_floor' => $order === 0,
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(BranchFloor $floor, array $data): BranchFloor
    {
        return DB::transaction(function () use ($floor, $data): BranchFloor {
            $order = array_key_exists('floor_order', $data)
                ? (int) $data['floor_order']
                : (int) $floor->floor_order;

            $floor->update([
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'floor_order' => $floor->is_ground_floor ? 0 : $order,
                'description' => array_key_exists('description', $data)
                    ? (isset($data['description']) && trim((string) $data['description']) !== '' ? trim((string) $data['description']) : null)
                    : $floor->description,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $floor->is_active,
            ]);

            return $floor->refresh();
        });
    }

    public function toggleActive(BranchFloor $floor): BranchFloor
    {
        /** @var BranchFloor */
        return $this->toggleActiveAction->execute($floor);
    }

    public function destroy(BranchFloor $floor): bool
    {
        return DB::transaction(function () use ($floor): bool {
            if ($floor->is_ground_floor) {
                $totalFloors = BranchFloor::query()
                    ->where('ambulatory_id', $floor->ambulatory_id)
                    ->count();

                if ($totalFloors <= 1 || $floor->spaces()->exists()) {
                    throw ValidationException::withMessages([
                        'floor' => 'No puedes eliminar la Planta Baja mientras sea el único nivel o contenga espacios registrados.',
                    ]);
                }
            }

            if ($floor->spaces()->exists()) {
                throw ValidationException::withMessages([
                    'floor' => 'Primero reubica o elimina los espacios operativos de este piso antes de eliminarlo.',
                ]);
            }

            return (bool) $floor->delete();
        });
    }
}
