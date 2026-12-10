<?php

namespace App\Http\Controllers\Ambulatories;

use App\Contracts\AmbulatoryServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ambulatory\StoreAmbulatoryRequest;
use App\Http\Requests\Ambulatory\UpdateAmbulatoryRequest;
use App\Http\Resources\Ambulatory\AmbulatoryResource;
use App\Models\Ambulatory;
use App\Models\HealthCenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AmbulatoriesController extends Controller
{
    public function __construct(
        protected AmbulatoryServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Ambulatory::class);

        $items = $this->service->getList($request->query())
            ->through(fn (Ambulatory $item): array => (new AmbulatoryResource($item))->resolve());

        return Inertia::render('ambulatories/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'status', 'health_center_id', 'per_page']),
            'healthCenters' => fn () => HealthCenter::query()
                ->orderBy('name')
                ->get(['id', 'name', 'is_active'])
                ->map(static fn (HealthCenter $hc): array => [
                    'id' => $hc->id,
                    'name' => $hc->name,
                    'is_active' => (bool) $hc->is_active,
                ])
                ->values()
                ->all(),
        ]);
    }

    public function store(StoreAmbulatoryRequest $request): RedirectResponse
    {
        $this->service->store(
            $request->validated(),
            $request->file('image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Sucursal creada exitosamente.'),
        ]);

        return to_route('ambulatories.index');
    }

    public function edit(Request $request, Ambulatory $item): Response
    {
        Gate::authorize('update', $item);

        $item->load('healthCenter:id,name');

        $items = $this->service->getList($request->query())
            ->through(fn (Ambulatory $record): array => (new AmbulatoryResource($record))->resolve());

        return Inertia::render('ambulatories/Index', [
            'items' => fn () => $items,
            'filters' => $request->only(['search', 'status', 'health_center_id', 'per_page']),
            'healthCenters' => fn () => HealthCenter::query()
                ->orderBy('name')
                ->get(['id', 'name', 'is_active'])
                ->map(static fn (HealthCenter $hc): array => [
                    'id' => $hc->id,
                    'name' => $hc->name,
                    'is_active' => (bool) $hc->is_active,
                ])
                ->values()
                ->all(),
            'item' => fn () => (new AmbulatoryResource($item))->resolve(),
        ]);
    }

    public function update(UpdateAmbulatoryRequest $request, Ambulatory $item): RedirectResponse
    {
        $this->service->update(
            $item,
            $request->validated(),
            $request->file('image'),
            $request->boolean('remove_image'),
        );

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Sucursal actualizada exitosamente.'),
        ]);

        return to_route('ambulatories.index');
    }

    public function toggleActive(Ambulatory $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Sucursal activada exitosamente.')
            : __('Sucursal desactivada exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('ambulatories.index')
            : back(fallback: route('ambulatories.index'));
    }

    public function destroy(Ambulatory $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Sucursal eliminada exitosamente.'),
        ]);

        return to_route('ambulatories.index');
    }
}
