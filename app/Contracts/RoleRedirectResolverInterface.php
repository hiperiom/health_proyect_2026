<?php

namespace App\Contracts;

use App\Models\User;
use Illuminate\Http\RedirectResponse;

interface RoleRedirectResolverInterface
{
    /**
     * Resolve the slug of the role the user is currently acting as.
     */
    public function activeRoleSlug(User $user): ?string;

    /**
     * Determine whether the user is currently acting under the given role slug.
     */
    public function isActingAs(User $user, string $roleSlug): bool;

    /**
     * Resolve the canonical home route name for a given role slug.
     */
    public function homeRouteNameForRoleSlug(?string $roleSlug): string;

    /**
     * Resolve the canonical home URL for a given role slug.
     */
    public function homeUrlForRoleSlug(?string $roleSlug): string;

    /**
     * Resolve the canonical home route name for the user's active role.
     */
    public function homeRouteName(User $user): string;

    /**
     * Resolve the canonical home URL for the user's active role.
     */
    public function homeUrl(User $user): string;

    /**
     * Build a redirect response to the user's active-role home route.
     */
    public function redirectToHome(User $user): RedirectResponse;

    /**
     * Build the post-login redirect response respecting role selection,
     * active role home rules, and facility selection.
     */
    public function redirectAfterLogin(User $user): RedirectResponse;

    /**
     * Build a post-process redirect response based on the user's active role.
     *
     * When the active role slug matches an entry in `$roleOverrides`, the
     * user is redirected to that role-specific route (either a route name
     * string or `['route' => string, 'parameters' => array<string, mixed>]`).
     * Otherwise, the user is redirected to `$defaultRoute`.
     *
     * @param  array<string, mixed>  $defaultParameters
     * @param  array<string, string|array{route: string, parameters?: array<string, mixed>}>  $roleOverrides
     */
    public function redirectAfterProcess(
        User $user,
        string $defaultRoute,
        array $defaultParameters = [],
        array $roleOverrides = [],
    ): RedirectResponse;
}
