<?php

namespace App\Http\Controllers\Users;

use App\Contracts\UserServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AssignRolesRequest;
use App\Http\Requests\Users\AssignUserPermissionsRequest;
use App\Http\Requests\Users\CheckDniRequest;
use App\Http\Requests\Users\CheckEmailRequest;
use App\Http\Requests\Users\StoreUserPhotoRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        protected UserServiceInterface $userService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        return Inertia::render(
            'users/Index',
            $this->userService->indexData($request->only(['search', 'role', 'per_page'])),
        );
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $result = $this->userService->store($request->validated(), $request->user()?->id);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result['passwordSetupSent']
                ? __('Usuario creado exitosamente. Se envió un enlace de activación al correo registrado.')
                : __('Usuario creado exitosamente.'),
        ]);

        return to_route('users.index');
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('update', $user);

        return Inertia::render(
            'users/Index',
            $this->userService->editData($user, $request->only(['search', 'role', 'per_page'])),
        );
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $result = $this->userService->update($user, $request->validated(), $request->user());

        if ($result['error'] !== null) {
            return $this->denyWithError($result['error']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Usuario actualizado exitosamente.')]);

        return to_route('users.index');
    }

    public function checkEmail(CheckEmailRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $ignoreId = $request->validated('ignore_id');

        return response()->json([
            'exists' => $this->userService->emailExists(
                (string) $request->validated('email'),
                $ignoreId !== null ? (int) $ignoreId : null,
            ),
        ]);
    }

    public function checkDni(CheckDniRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $ignoreId = $request->validated('ignore_id');

        return response()->json([
            'exists' => $this->userService->dniExists(
                (string) $request->validated('dni'),
                $ignoreId !== null ? (int) $ignoreId : null,
            ),
        ]);
    }

    public function photoStore(StoreUserPhotoRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $result = $this->userService->storePhoto($user, $request->file('photo'), $request->user());

        if ($result['error'] !== null) {
            return $this->denyWithError($result['error']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto de perfil actualizada.')]);
        Inertia::flash('userProfilePhotoUrl', $result['photoUrl']);

        return back();
    }

    public function photoDestroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        $result = $this->userService->destroyPhoto($user, $request->user());

        if ($result['error'] !== null) {
            return $this->denyWithError($result['error']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto de perfil eliminada.')]);
        Inertia::flash('userProfilePhotoUrl', null);

        return back();
    }

    public function resetPassword(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('resetPassword', $user);

        $result = $this->userService->resetPassword($user, $request->user());

        if ($result['error'] !== null) {
            return $this->denyWithError($result['error']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Enlace de restablecimiento de contraseña enviado al correo del usuario.')]);

        return to_route('users.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        $result = $this->userService->destroy($user, $request->user());

        if ($result['error'] !== null) {
            return $this->denyWithError($result['error']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Usuario eliminado exitosamente.')]);

        return to_route('users.index');
    }

    public function assignPermissions(AssignUserPermissionsRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('assignPermissions', $user);

        $result = $this->userService->assignPermissions(
            $user,
            $request->validated('permission_ids') ?? [],
            $request->user(),
        );

        if ($result['error'] !== null) {
            return $this->denyWithError($result['error']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permisos actualizados exitosamente.')]);

        return to_route('users.index');
    }

    public function assignRoles(AssignRolesRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('assignRoles', $user);

        $result = $this->userService->assignRoles($user, $request->validated('role_ids') ?? [], $request->user());

        if ($result['error'] !== null) {
            return $this->denyWithError($result['error']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Roles actualizados exitosamente.')]);

        return to_route('users.index');
    }

    private function denyWithError(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }
}
