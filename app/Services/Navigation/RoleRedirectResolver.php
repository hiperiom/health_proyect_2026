<?php

namespace App\Services\Navigation;

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\HealthCenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;

class RoleRedirectResolver implements RoleRedirectResolverInterface
{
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
        if ($roleSlug !== null && trim($roleSlug) !== '') {
            return 'role.dashboard';
        }

        return 'dashboard';
    }

    public function homeUrlForRoleSlug(?string $roleSlug): string
    {
        if ($roleSlug !== null && trim($roleSlug) !== '') {
            return route('role.dashboard', ['role' => strtolower(trim($roleSlug))], false);
        }

        return route('dashboard', [], false);
    }

    public function homeRouteName(User $user): string
    {
        return $this->homeRouteNameForRoleSlug($this->activeRoleSlug($user));
    }

    public function homeUrl(User $user): string
    {
        return $this->homeUrlForRoleSlug($this->activeRoleSlug($user));
    }

    public function redirectToHome(User $user): RedirectResponse
    {
        $roleSlug = $this->activeRoleSlug($user);

        if ($roleSlug !== null && trim($roleSlug) !== '') {
            $normalizedSlug = strtolower(trim($roleSlug));
            URL::defaults(['role' => $normalizedSlug]);

            return to_route('role.dashboard', ['role' => $normalizedSlug]);
        }

        return to_route('dashboard');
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

        if ($roleSlug !== null && trim($roleSlug) !== '') {
            URL::defaults(['role' => strtolower(trim($roleSlug))]);
        }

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
