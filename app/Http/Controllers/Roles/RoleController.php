<?php

namespace App\Http\Controllers\Roles;

use App\Contracts\RoleServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Roles\AssignModulePermissionsRequest;
use App\Http\Requests\Roles\AssignModulesRequest;
use App\Http\Requests\Roles\AssignRolePermissionsRequest;
use App\Http\Requests\Roles\StoreRoleRequest;
use App\Http\Requests\Roles\UpdateRoleRequest;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(
        protected RoleServiceInterface $roleService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Role::class);

        return Inertia::render(
            'roles/Index',
            $this->roleService->indexData($request->only(['search', 'per_page'])),
        );
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        Gate::authorize('create', Role::class);

        $this->roleService->store($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rol creado exitosamente.')]);

        return to_route('roles.index');
    }

    public function edit(Request $request, string $item): Response
    {
        $role = Role::query()->findOrFail($item);
        Gate::authorize('update', $role);

        return Inertia::render('roles/Index', $this->roleService->editData($role));
    }

    public function update(UpdateRoleRequest $request, string $item): RedirectResponse
    {
        $role = Role::query()->findOrFail($item);
        Gate::authorize('update', $role);

        $this->roleService->update($role, $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rol actualizado exitosamente.')]);

        return to_route('roles.index');
    }

    public function destroy(Request $request, string $item): RedirectResponse
    {
        $role = Role::query()->findOrFail($item);
        Gate::authorize('delete', $role);

        $this->roleService->destroy($role);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Rol eliminado exitosamente.')]);

        return to_route('roles.index');
    }

    public function assignPermissions(AssignRolePermissionsRequest $request, string $item): RedirectResponse
    {
        $role = Role::query()->findOrFail($item);
        Gate::authorize('assignPermissions', $role);

        $this->roleService->assignPermissions($role, $request->validated('permission_ids') ?? []);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permisos actualizados exitosamente.')]);

        return to_route('roles.index');
    }

    public function assignModules(AssignModulesRequest $request, string $item): RedirectResponse
    {
        $role = Role::query()->findOrFail($item);
        Gate::authorize('assignModules', $role);

        $this->roleService->assignModules($role, $request->validated('module_ids') ?? []);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Módulos actualizados exitosamente.')]);

        return to_route('roles.index');
    }

    public function assignModulePermissions(AssignModulePermissionsRequest $request, string $item): RedirectResponse
    {
        $role = Role::query()->findOrFail($item);
        Gate::authorize('assignModulePermissions', $role);

        $data = $request->validated();
        $this->roleService->assignModulePermissions($role, (int) $data['module_id'], $data['permission_ids'] ?? []);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permisos actualizados para el módulo.')]);

        return to_route('roles.index');
    }
}
