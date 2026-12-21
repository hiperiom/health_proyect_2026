<?php

namespace App\Http\Controllers\HealthCenters;

use App\Contracts\BranchInfrastructureServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class HealthCenterBranchesController extends Controller
{
    public function __construct(
        protected BranchInfrastructureServiceInterface $service,
    ) {}

    public function store(StoreBranchRequest $request, HealthCenter $healthCenter): RedirectResponse
    {
        $branch = $this->service->storeForCenter(
            $healthCenter,
            $request->validated(),
            $request->file('image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Sucursal creada exitosamente con Planta Baja (PB) automática.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
            'tab' => 'floors',
        ]);
    }

    public function update(
        UpdateBranchRequest $request,
        HealthCenter $healthCenter,
        Ambulatory $branch,
    ): RedirectResponse {
        $this->service->update(
            $branch,
            $request->validated(),
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Sucursal actualizada exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $branch->uuid,
        ]);
    }

    public function toggleActive(HealthCenter $healthCenter, Ambulatory $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);

        $updated = $this->service->toggleActive($branch);
        $message = $updated->is_active
            ? __('Sucursal activada exitosamente.')
            : __('Sucursal desactivada. Sus pisos y espacios quedan bloqueados operativamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return back(fallback: route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'branch' => $updated->uuid,
        ]));
    }

    public function destroy(HealthCenter $healthCenter, Ambulatory $branch): RedirectResponse
    {
        Gate::authorize('delete', $branch);

        $this->service->destroy($branch);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Sucursal eliminada exitosamente.'),
        ]);

        return to_route('health-centers.index', [
            'center' => $healthCenter->uuid,
            'tab' => 'branches',
        ]);
    }
}
