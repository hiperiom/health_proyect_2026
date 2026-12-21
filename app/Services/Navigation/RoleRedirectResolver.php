<?php

namespace App\Services\Navigation;

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\HealthCenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;

class RoleRedirectResolver implements RoleRedirectResolverInterface
{
    /**
     * Canonical home route names by active role slug.
     *
     * Any role not explicitly listed defaults to `dashboard`, whose
     * controller resolves role-specific dashboard modes and fallbacks.
     *
     * @var array<string, string>
     */
    private const ROLE_HOME_ROUTES = [
        'paciente' => 'patient-dashboard.index',
    ];

    /**
     * Roles that skip health-center / branch selection on entry.
     *
     * @var list<string>
     */
    private const ROLES_SKIPPING_FACILITY_SELECTION = [
        'paciente',
    ];

    public function activeRoleSlug(User $user): ?string
    {
        return ($user->activeRole ?? $user->primaryRole())?->slug;
    }

    public function isActingAs(User $user, string $roleSlug): bool
    {
        return $this->activeRoleSlug($user) === $roleSlug;
    }

    public function homeRouteNameForRoleSlug(?string $roleSlug): string
    {
        if ($roleSlug !== null && isset(self::ROLE_HOME_ROUTES[$roleSlug])) {
            return self::ROLE_HOME_ROUTES[$roleSlug];
        }

        return 'dashboard';
    }

    public function homeUrlForRoleSlug(?string $roleSlug): string
    {
        return route($this->homeRouteNameForRoleSlug($roleSlug));
    }

    public function homeRouteName(User $user): string
    {
        return $this->homeRouteNameForRoleSlug($this->activeRoleSlug($user));
    }

    public function homeUrl(User $user): string
    {
        return route($this->homeRouteName($user));
    }

    public function redirectToHome(User $user): RedirectResponse
    {
        return to_route($this->homeRouteName($user));
    }

    public function redirectAfterLogin(User $user): RedirectResponse
    {
        if ($user->requiresRoleSelection()) {
            return redirect()->route('role.selection');
        }

        $roleSlug = $this->activeRoleSlug($user);

        if ($roleSlug !== null && in_array($roleSlug, self::ROLES_SKIPPING_FACILITY_SELECTION, true)) {
            if ($roleSlug === 'paciente' && $user->needsPatientProfileCompletion()) {
                return to_route('patient.profile.complete');
            }

            return $this->redirectToHome($user);
        }

        if ($this->hasActiveHealthCenters()) {
            return redirect()->route('facility.selection');
        }

        return redirect()->intended($this->homeUrl($user));
    }

    /**
     * @param  array<string, mixed>  $defaultParameters
     * @param  array<string, string|array{route: string, parameters?: array<string, mixed>}>  $roleOverrides
     */
    public function redirectAfterProcess(
        User $user,
        string $defaultRoute,
        array $defaultParameters = [],
        array $roleOverrides = [],
    ): RedirectResponse {
        $roleSlug = $this->activeRoleSlug($user);

        if ($roleSlug !== null && isset($roleOverrides[$roleSlug])) {
            $override = $roleOverrides[$roleSlug];

            if (is_array($override)) {
                return to_route($override['route'], $override['parameters'] ?? []);
            }

            return to_route($override);
        }

        return to_route($defaultRoute, $defaultParameters);
    }

    private function hasActiveHealthCenters(): bool
    {
        return Schema::hasTable('health_centers')
            && HealthCenter::query()->where('is_active', true)->exists();
    }
}
