<?php

namespace App\Http\Controllers\States;

use App\Contracts\StateServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\State\StoreStateRequest;
use App\Http\Requests\State\UpdateStateRequest;
use App\Http\Resources\State\StateResource;
use App\Models\State;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class StatesController extends Controller
{
    public function __construct(protected StateServiceInterface $service) {}

    public function index(Request $request): HttpResponse
    {
        Gate::authorize('viewAny', State::class);

        $cached = $this->service->getCachedList($request->query());

        $response = Inertia::render('states/Index', [
            'items' => fn () => $cached['items'],
            'filters' => $request->only(['search', 'status', 'per_page']),
        ])->toResponse($request);

        $response->headers->set('X-Geo-Cache', $cached['cacheStatus']);
        $response->headers->set('X-Geo-Cache-Key', $cached['cacheKey']);

        return $response;
    }

    public function store(StoreStateRequest $request): RedirectResponse
    {
        Gate::authorize('create', State::class);

        $this->service->store($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estado creado exitosamente.')]);

        return to_route('states.index');
    }

    public function edit(Request $request, State $item): HttpResponse
    {
        Gate::authorize('update', $item);

        $cached = $this->service->getCachedList($request->query());

        $response = Inertia::render('states/Index', [
            'items' => fn () => $cached['items'],
            'filters' => $request->only(['search', 'status', 'per_page']),
            'item' => fn () => (new StateResource($item))->resolve(),
        ])->toResponse($request);

        $response->headers->set('X-Geo-Cache', $cached['cacheStatus']);
        $response->headers->set('X-Geo-Cache-Key', $cached['cacheKey']);

        return $response;
    }

    public function update(UpdateStateRequest $request, State $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $this->service->update($item, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estado actualizado exitosamente.')]);

        return to_route('states.index');
    }

    public function toggleActive(Request $request, State $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Estado activado exitosamente.')
            : __('Estado desactivado junto con sus municipios y parroquias.');

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('states.index')
            : back(fallback: route('states.index'));
    }

    public function destroy(Request $request, State $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estado eliminado exitosamente.')]);

        return to_route('states.index');
    }
}
