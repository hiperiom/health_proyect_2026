<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoleSelection
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->requiresRoleSelection() && $user->active_role_id === null) {
            if ($request->routeIs('role.selection') || $request->routeIs('role.selection.store')) {
                return $next($request);
            }

            return redirect()->route('role.selection');
        }

        if ($user) {
            $activeRole = $user->activeRole ?? $user->primaryRole();

            if ($activeRole?->slug === 'doctor') {
                $doctor = $user->doctor()->first();

                if ($doctor !== null && ! $doctor->hasOperationalFacility()) {
                    if (
                        $request->routeIs('role.selection')
                        || $request->routeIs('role.selection.store')
                        || $request->routeIs('facility.selection')
                        || $request->routeIs('facility.selection.store')
                        || $request->routeIs('branch.selection')
                        || $request->routeIs('branch.selection.store')
                        || $request->routeIs('switch-role')
                    ) {
                        return $next($request);
                    }

                    if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
                        return redirect()->route('facility.selection');
                    }

                    abort(403, 'Debes estar asociado a un centro de salud y una sucursal activos para operar como médico.');
                }
            }
        }

        return $next($request);
    }
}
