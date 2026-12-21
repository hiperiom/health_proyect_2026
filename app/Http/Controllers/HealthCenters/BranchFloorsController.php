<?php

namespace App\Http\Controllers\HealthCenters;

use App\Contracts\BranchFloorServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\BranchFloor\StoreBranchFloorRequest;
use App\Http\Requests\BranchFloor\UpdateBranchFloorRequest;
use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\HealthCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class BranchFloorsController extends Controller
{
    public function __construct(
        protected BranchFloorServiceInterface $service,
    ) {}

    public function store(
        StoreBranchFloorRequest $request,
        HealthCenter $healthCenter,
        Ambulatory $branch,
    ): RedirectResponse {
        $floor = $this->service->storeForBranch($branch, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Piso creado exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $floor->uuid,
            'tab' => 'spaces',
        ]);
    }

    public function update(
        UpdateBranchFloorRequest $request,
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
    ): RedirectResponse {
        $this->service->update($floor, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Piso actualizado exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $floor->uuid,
        ]);
    }

    public function toggleActive(
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
    ): RedirectResponse {
        Gate::authorize('update', $floor);

        $updated = $this->service->toggleActive($floor);
        $message = $updated->is_active
            ? __('Piso activado exitosamente.')
            : __('Piso desactivado. Sus espacios operativos quedan bloqueados.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return back(fallback: route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $updated->uuid,
        ]));
    }

    public function destroy(
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
    ): RedirectResponse {
        Gate::authorize('delete', $floor);

        $this->service->destroy($floor);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Piso eliminado exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'tab' => 'floors',
        ]);
    }
}
