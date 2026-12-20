<?php

namespace App\Http\Controllers\Permissions;

use App\Contracts\PermissionServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Permissions\StorePermissionRequest;
use App\Http\Requests\Permissions\UpdatePermissionRequest;
use App\Models\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function __construct(
        protected PermissionServiceInterface $permissionService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Permission::class);

        return Inertia::render(
            'permissions/Index',
            $this->permissionService->indexData($request->only(['search', 'module', 'per_page'])),
        );
    }

    public function store(StorePermissionRequest $request): RedirectResponse
    {
        Gate::authorize('create', Permission::class);

        $this->permissionService->store($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permiso creado exitosamente.')]);

        return to_route('permissions.index');
    }

    public function edit(Request $request, Permission $item): Response
    {
        Gate::authorize('update', $item);

        return Inertia::render('permissions/Index', [
            'item' => $this->permissionService->editData($item),
        ]);
    }

    public function update(UpdatePermissionRequest $request, Permission $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $this->permissionService->update($item, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permiso actualizado exitosamente.')]);

        return to_route('permissions.index');
    }

    public function destroy(Request $request, Permission $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $this->permissionService->destroy($item);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permiso eliminado exitosamente.')]);

        return to_route('permissions.index');
    }
}
