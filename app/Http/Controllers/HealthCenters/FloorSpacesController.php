<?php

namespace App\Http\Controllers\HealthCenters;

use App\Contracts\FacilitySpaceServiceInterface;
use App\Enums\SpaceOperationalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\FacilitySpace\StoreFacilitySpaceRequest;
use App\Http\Requests\FacilitySpace\UpdateFacilitySpaceRequest;
use App\Http\Requests\FacilitySpace\UpdateSpaceOperationalStatusRequest;
use App\Models\Ambulatory;
use App\Models\BranchFloor;
use App\Models\FacilitySpace;
use App\Models\HealthCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class FloorSpacesController extends Controller
{
    public function __construct(
        protected FacilitySpaceServiceInterface $service,
    ) {}

    public function store(
        StoreFacilitySpaceRequest $request,
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
    ): RedirectResponse {
        $space = $this->service->storeForFloor($floor, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Espacio operativo :code creado exitosamente.', ['code' => $space->code]),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $floor->uuid,
            'tab' => 'spaces',
        ]);
    }

    public function update(
        UpdateFacilitySpaceRequest $request,
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
        FacilitySpace $space,
    ): RedirectResponse {
        $this->service->update($space, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Espacio operativo actualizado exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $floor->uuid,
            'tab' => 'spaces',
        ]);
    }

    public function toggleActive(
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
        FacilitySpace $space,
    ): RedirectResponse {
        Gate::authorize('update', $space);

        $updated = $this->service->toggleActive($space);
        $message = $updated->is_active
            ? __('Espacio operativo activado exitosamente.')
            : __('Espacio operativo desactivado e impedido para nuevas asignaciones.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return back(fallback: route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $floor->uuid,
            'tab' => 'spaces',
        ]));
    }

    public function updateOperationalStatus(
        UpdateSpaceOperationalStatusRequest $request,
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
        FacilitySpace $space,
    ): RedirectResponse {
        $status = SpaceOperationalStatus::from((string) $request->validated('operational_status'));
        $this->service->updateOperationalStatus($space, $status);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Estado operativo actualizado a :status.', ['status' => $status->label()]),
        ]);

        return back(fallback: route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $floor->uuid,
            'tab' => 'spaces',
        ]));
    }

    public function destroy(
        HealthCenter $healthCenter,
        Ambulatory $branch,
        BranchFloor $floor,
        FacilitySpace $space,
    ): RedirectResponse {
        Gate::authorize('delete', $space);

        $this->service->destroy($space);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Espacio operativo eliminado exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'floor' => $floor->uuid,
            'tab' => 'spaces',
        ]);
    }
}
