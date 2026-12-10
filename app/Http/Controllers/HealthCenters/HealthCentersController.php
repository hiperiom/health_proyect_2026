<?php

namespace App\Http\Controllers\HealthCenters;

use App\Contracts\HealthCenterServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\HealthCenter\StoreHealthCenterRequest;
use App\Http\Requests\HealthCenter\UpdateHealthCenterRequest;
use App\Http\Resources\HealthCenter\HealthCenterResource;
use App\Models\HealthCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class HealthCentersController extends Controller
{
    public function __construct(
        protected HealthCenterServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', HealthCenter::class);

        $items = $this->service->getList($request->query())
            ->through(fn (HealthCenter $item): array => (new HealthCenterResource($item))->resolve());

        return Inertia::render('health_centers/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'status', 'center_type', 'branches_filter', 'per_page']),
            'centerTypes' => HealthCenter::CENTER_TYPES,
            'branchOptions' => fn () => $this->service->getBranchOptions(),
        ]);
    }

    public function store(StoreHealthCenterRequest $request): RedirectResponse
    {
        $this->service->store(
            $request->validated(),
            $request->file('image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Centro de salud creado exitosamente.'),
        ]);

        return to_route('health-centers.index');
    }

    public function edit(Request $request, HealthCenter $item): Response
    {
        Gate::authorize('update', $item);

        $item->load('branches')->loadCount('branches');

        $items = $this->service->getList($request->query())
            ->through(fn (HealthCenter $record): array => (new HealthCenterResource($record))->resolve());

        return Inertia::render('health_centers/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'status', 'center_type', 'branches_filter', 'per_page']),
            'centerTypes' => HealthCenter::CENTER_TYPES,
            'branchOptions' => fn () => $this->service->getBranchOptions(),
            'item' => fn () => (new HealthCenterResource($item))->resolve(),
        ]);
    }

    public function update(UpdateHealthCenterRequest $request, HealthCenter $item): RedirectResponse
    {
        $this->service->update(
            $item,
            $request->validated(),
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Centro de salud actualizado exitosamente.'),
        ]);

        return to_route('health-centers.index');
    }

    public function toggleActive(HealthCenter $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Centro de salud activado exitosamente.')
            : __('Centro de salud desactivado exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('health-centers.index')
            : back(fallback: route('health-centers.index'));
    }

    public function destroy(HealthCenter $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Centro de salud eliminado exitosamente.'),
        ]);

        return to_route('health-centers.index');
    }
}
