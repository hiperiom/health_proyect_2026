<?php

namespace App\Http\Controllers\Municipalities;

use App\Contracts\MunicipalityServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Municipality\StoreMunicipalityRequest;
use App\Http\Requests\Municipality\UpdateMunicipalityRequest;
use App\Http\Resources\Municipality\MunicipalityResource;
use App\Models\Municipality;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class MunicipalitiesController extends Controller
{
    public function __construct(protected MunicipalityServiceInterface $service) {}

    public function index(Request $request): HttpResponse
    {
        Gate::authorize('viewAny', Municipality::class);

        $cached = $this->service->getCachedList($request->query());

        $response = Inertia::render('municipalities/Index', [
            'items' => fn () => $cached['items'],
            'filters' => $request->only(['search', 'status', 'per_page']),
        ])->toResponse($request);

        $response->headers->set('X-Geo-Cache', $cached['cacheStatus']);
        $response->headers->set('X-Geo-Cache-Key', $cached['cacheKey']);

        return $response;
    }

    public function store(StoreMunicipalityRequest $request): RedirectResponse
    {
        Gate::authorize('create', Municipality::class);

        $this->service->store($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipio creado exitosamente.')]);

        return to_route('municipalities.index');
    }

    public function edit(Request $request, Municipality $item): HttpResponse
    {
        Gate::authorize('update', $item);

        $cached = $this->service->getCachedList($request->query());

        $response = Inertia::render('municipalities/Index', [
            'items' => fn () => $cached['items'],
            'filters' => $request->only(['search', 'status', 'per_page']),
            'item' => fn () => (new MunicipalityResource($item))->resolve(),
        ])->toResponse($request);

        $response->headers->set('X-Geo-Cache', $cached['cacheStatus']);
        $response->headers->set('X-Geo-Cache-Key', $cached['cacheKey']);

        return $response;
    }

    public function update(UpdateMunicipalityRequest $request, Municipality $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $this->service->update($item, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipio actualizado exitosamente.')]);

        return to_route('municipalities.index');
    }

    public function toggleActive(Request $request, Municipality $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $updated = $this->service->toggleActive($item);
        $message = $updated->is_active
            ? __('Municipio activado exitosamente.')
            : __('Municipio desactivado junto con sus parroquias.');

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return str_contains(url()->previous(), '/edit')
            ? to_route('municipalities.index')
            : back(fallback: route('municipalities.index'));
    }

    public function destroy(Request $request, Municipality $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->service->destroy($item);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Municipio eliminado exitosamente.')]);

        return to_route('municipalities.index');
    }
}
