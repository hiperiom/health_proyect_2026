<?php

namespace App\Http\Controllers\Modules;

use App\Contracts\ModuleServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Modules\StoreModuleRequest;
use App\Http\Requests\Modules\UpdateModuleRequest;
use App\Models\Module;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ModuleController extends Controller
{
    public function __construct(
        protected ModuleServiceInterface $moduleService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Module::class);

        return Inertia::render(
            'modules/Index',
            $this->moduleService->indexData($request->only(['search', 'type', 'per_page'])),
        );
    }

    public function store(StoreModuleRequest $request): RedirectResponse
    {
        Gate::authorize('create', Module::class);

        $data = $request->validated();
        $result = $this->moduleService->storeAndScaffold($data);
        $generated = $result['generated'];

        Inertia::flash('toast', [
            'type' => $generated['success'] ? 'success' : 'error',
            'message' => $generated['success']
                ? __('Módulo guardado, CRUD generado para ":name" y permisos de superusuario actualizados.', [
                    'name' => $data['name'],
                ])
                : __('Módulo guardado, pero no se pudo generar el CRUD: :error', [
                    'error' => $generated['error'],
                ]),
        ]);

        return to_route('modules.index');
    }

    public function edit(Request $request, Module $item): Response
    {
        Gate::authorize('update', $item);

        return Inertia::render('modules/Index', $this->moduleService->editData($item));
    }

    public function update(UpdateModuleRequest $request, Module $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $this->moduleService->update($item, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Módulo actualizado exitosamente.')]);

        return to_route('modules.index');
    }

    public function destroy(Request $request, Module $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->moduleService->destroy($item);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Módulo eliminado exitosamente.')]);

        return to_route('modules.index');
    }
}
