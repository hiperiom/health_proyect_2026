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
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ParishesController extends Controller
{
    public function __construct(
        protected ParishServiceInterface $service,
    ) {}

    public function index(Request $request): HttpResponse
    {
        Gate::authorize('viewAny', Parish::class);

        $cached = $this->service->getCachedList($request->query());

        $response = Inertia::render('parishes/Index', [
            'items' => fn () => $cached['items'],
            'availableStates' => fn () => $this->service->getStateOptions(),
            'availableMunicipalities' => fn () => $this->service->getMunicipalityOptions(),
            'filters' => $request->only(['search', 'state_id', 'municipality_id', 'status', 'per_page']),
        ])->toResponse($request);

        $response->headers->set('X-Geo-Cache', $cached['cacheStatus']);
        $response->headers->set('X-Geo-Cache-Key', $cached['cacheKey']);

        return $response;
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

    public function edit(Request $request, Parish $item): HttpResponse
    {
        Gate::authorize('update', $item);

        $item->load(['municipality:id,name,state_id', 'municipality.state:id,name']);

        $cached = $this->service->getCachedList($request->query());

        $response = Inertia::render('parishes/Index', [
            'items' => fn () => $cached['items'],
            'availableStates' => fn () => $this->service->getStateOptions(),
            'availableMunicipalities' => fn () => $this->service->getMunicipalityOptions(),
            'filters' => $request->only(['search', 'state_id', 'municipality_id', 'status', 'per_page']),
            'item' => fn () => (new ParishResource($item))->resolve(),
        ])->toResponse($request);

        $response->headers->set('X-Geo-Cache', $cached['cacheStatus']);
        $response->headers->set('X-Geo-Cache-Key', $cached['cacheKey']);

        return $response;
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

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Parroquia activada exitosamente.')
            : __('Parroquia desactivada exitosamente.');

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $message,
        ]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('parishes.index')
            : back(fallback: route('parishes.index'));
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
