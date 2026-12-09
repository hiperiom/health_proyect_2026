<?php

namespace App\Http\Controllers\Parishes;

use App\Contracts\ParishServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Parish\StoreParishRequest;
use App\Http\Requests\Parish\UpdateParishRequest;
use App\Http\Resources\Parish\ParishResource;
use App\Models\Parish;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ParishesController extends Controller
{
    public function __construct(
        protected ParishServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Parish::class);

        $items = $this->service->getList($request->query())
            ->through(fn (Parish $item): array => (new ParishResource($item))->resolve());

        return Inertia::render('parishes/Index', [
            'items' => fn () => $items,
            'availableStates' => fn () => $this->service->getStateOptions(),
            'availableMunicipalities' => fn () => $this->service->getMunicipalityOptions(),
            'filters' => $request->only(['search', 'state_id', 'municipality_id', 'per_page']),
        ]);
    }

    public function store(StoreParishRequest $request): RedirectResponse
    {
        $this->service->store($request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Parroquia creada exitosamente.'),
        ]);

        return to_route('parishes.index');
    }

    public function edit(Request $request, Parish $item): Response
    {
        Gate::authorize('update', $item);

        $item->load(['municipality:id,name,state_id', 'municipality.state:id,name']);

        $items = $this->service->getList($request->query())
            ->through(fn (Parish $record): array => (new ParishResource($record))->resolve());

        return Inertia::render('parishes/Index', [
            'items' => fn () => $items,
            'availableStates' => fn () => $this->service->getStateOptions(),
            'availableMunicipalities' => fn () => $this->service->getMunicipalityOptions(),
            'filters' => $request->only(['search', 'state_id', 'municipality_id', 'per_page']),
            'item' => fn () => (new ParishResource($item))->resolve(),
        ]);
    }

    public function update(UpdateParishRequest $request, Parish $item): RedirectResponse
    {
        $this->service->update($item, $request->validated());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Parroquia actualizada exitosamente.'),
        ]);

        return to_route('parishes.index');
    }

    public function toggleActive(Parish $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $this->service->toggleActive($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Estado de la parroquia actualizado exitosamente.'),
        ]);

        return to_route('parishes.index');
    }

    public function destroy(Parish $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Parroquia eliminada exitosamente.'),
        ]);

        return to_route('parishes.index');
    }
}
