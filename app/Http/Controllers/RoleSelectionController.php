<?php

namespace App\Http\Controllers;

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\HealthCenter;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class RoleSelectionController extends Controller
{
    public function __construct(
        protected RoleRedirectResolverInterface $roleRedirect,
    ) {}

    /**
     * Canonical visual ordering for built-in clinical/admin roles.
     *
     * @var list<string>
     */
    private const ROLE_DISPLAY_ORDER = [
        'paciente',
        'doctor',
        'enfermeria',
        'asistencial',
        'administrador',
        'superusuario',
    ];

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return to_route('login');
        }

        $roles = $user->selectableRoles()
            ->sortBy(function (Role $role): int {
                $position = array_search($role->slug, self::ROLE_DISPLAY_ORDER, true);

                return $position === false ? 999 + $role->id : $position;
            })
            ->values();

        if ($roles->count() <= 1) {
            if ($roles->count() === 1) {
                $onlyRole = $roles->first();
                $user->update(['active_role_id' => $onlyRole->id]);
                $user->refresh()->loadMissing(['roles', 'activeRole']);

                if ($this->roleRedirect->isActingAs($user, 'paciente')) {
                    return $this->roleRedirect->redirectToHome($user);
                }
            }

            if ($this->hasActiveHealthCenters()) {
                return to_route('facility.selection');
            }

            return $this->roleRedirect->redirectToHome($user);
        }

        return Inertia::render('auth/RoleSelect', [
            'roles' => $roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'color_class' => $role->color_class,
                'text_class' => $role->text_class,
                'icon_svg' => $role->icon_svg,
            ])->values()->all(),
            'active_role_id' => $user->active_role_id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'role_id' => ['required', 'integer', 'exists:roles,id'],
        ]);

        $user = $request->user();

        if (! $user) {
            return to_route('login');
        }

        $role = Role::query()->findOrFail($request->integer('role_id'));

        if (! $user->canActAsRole($role->id)) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('No estás autorizado para usar este rol.'),
            ]);

            return to_route('role.selection');
        }

        $user->update(['active_role_id' => $role->id]);
        $user->refresh()->loadMissing(['roles', 'activeRole']);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => __('Rol activo cambiado a :role.', ['role' => $role->name]),
        ]);

        if ($this->roleRedirect->isActingAs($user, 'paciente')) {
            return $this->roleRedirect->redirectToHome($user);
        }

        if ($this->hasActiveHealthCenters()) {
            return to_route('facility.selection');
        }

        return $this->roleRedirect->redirectToHome($user);
    }

    private function hasActiveHealthCenters(): bool
    {
        return Schema::hasTable('health_centers')
            && HealthCenter::query()->where('is_active', true)->exists();
    }
}
