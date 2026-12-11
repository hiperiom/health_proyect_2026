<?php

namespace App\Http\Controllers;

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SwitchRoleController extends Controller
{
    public function __construct(
        protected RoleRedirectResolverInterface $roleRedirect,
    ) {}

    public function __invoke(Request $request): Response|RedirectResponse
    {
        $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $role = Role::query()->findOrFail($request->integer('role_id'));

        if (! $user->canActAsRole($role->id)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('No estás autorizado para usar este rol.'),
            ]);

            return $this->roleRedirect->redirectToHome($user);
        }

        $user->update(['active_role_id' => $role->id]);
        $user->refresh()->loadMissing(['roles', 'activeRole']);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Rol activo cambiado a :role.', ['role' => $role->name]),
        ]);

        return $this->roleRedirect->redirectToHome($user);
    }
}
