<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforce that the `{role}` segment in `/dashboard/{role}/...` exists and
 * matches the authenticated user's active role (preventing URL manipulation
 * and cross-role privilege escalation).
 *
 * Exception: an active `superusuario` may visit `/dashboard/{otherRole}/...`
 * to support the sidebar role-preview mode without dropping their session.
 *
 * Forgets the `role` route parameter after validating so downstream controller
 * signatures and AuditLogMiddleware parameter resolution remain untouched.
 */
class EnsureRoleRouteScope
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $routeRoleSlug = strtolower(trim((string) $request->route('role')));

        if ($routeRoleSlug === '') {
            abort(404);
        }

        $routeRole = Role::query()->where('slug', $routeRoleSlug)->first();

        if ($routeRole === null) {
            abort(404);
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();

        if ($activeRole === null) {
            abort(403, 'Tu cuenta no tiene un rol asignado.');
        }

        $isSuperuser = $activeRole->slug === Role::SUPERUSER_SLUG;

        if ($isSuperuser) {
            $request->attributes->set('route_role', $routeRole);
            $request->attributes->set('route_role_slug', $routeRoleSlug);
            $request->attributes->set('route_role_is_preview', $routeRoleSlug !== Role::SUPERUSER_SLUG);
        } else {
            if ($routeRoleSlug !== $activeRole->slug) {
                abort(403, 'No tienes autorización para acceder a las rutas de otro rol.');
            }

            $request->attributes->set('route_role', $activeRole);
            $request->attributes->set('route_role_slug', $activeRole->slug);
            $request->attributes->set('route_role_is_preview', false);
        }

        // Literal fallback tells Wayfinder's static parser that `role` has an
        // optional default (`role?: string | number`), while the line below sets
        // the real runtime role slug on Laravel's URL generator.
        URL::defaults(['role' => 'superusuario']);
        url()->defaults(['role' => $routeRoleSlug]);

        // Prevent `{role}` from shifting positional parameters in controllers
        // or interfering with AuditLogMiddleware::resolveTargetId().
        $request->route()?->forgetParameter('role');

        return $next($request);
    }
}
