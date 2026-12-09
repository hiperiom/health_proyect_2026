<?php

namespace App\Http\Controllers\States;

use App\Http\Controllers\Controller;
use App\Http\Requests\State\StoreStateRequest;
use App\Http\Requests\State\UpdateStateRequest;
use App\Http\Resources\State\StateResource;
use App\Models\State;
use App\Services\State\StateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class StatesController extends Controller
{
    public function __construct(protected StateService $service) {}

    public function index(Request $request): HttpResponse
    {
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
        $this->service->store($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estado creado exitosamente.')]);

        return to_route('states.index');
    }

    public function edit(Request $request, State $item): HttpResponse
    {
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
        $this->service->update($item, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estado actualizado exitosamente.')]);

        return to_route('states.index');
    }

    public function toggleActive(Request $request, State $item): RedirectResponse
    {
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
        $this->service->destroy($item);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Estado eliminado exitosamente.')]);

        return to_route('states.index');
    }
}
