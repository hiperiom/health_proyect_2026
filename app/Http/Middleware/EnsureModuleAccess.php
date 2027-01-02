<?php

namespace App\Http\Middleware;

use App\Contracts\AppointmentBookingAuditServiceInterface;
use App\Http\Controllers\PlaceholderModuleController;
use App\Models\AppointmentBooking;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Block access to module-prefixed routes when the authenticated user
 * does not have the corresponding module assigned to the role they
 * are currently active in.
 *
 * The superusuario always has access to every module, but only when
 * the user is *active as* superusuario. Holding the role without
 * being active in it is not enough — the user must have explicitly
 * switched to it. This prevents a "superusuario + paciente" user
 * from accessing admin routes while acting as paciente.
 *
 * Hard rules (enforced in code, regardless of module assignments):
 *  - Placeholder (unimplemented) modules are only visible to an
 *    active superusuario.
 *  - The system administration modules (`roles`, `permissions`,
 *    `modules`) are only accessible while active as superusuario.
 *    Assigning them to another role does not grant access.
 *  - All other modules (including those for `paciente`) are governed
 *    strictly by the active role's assignments in `roles_modules`
 *    (managed exclusively by superusuario in `/roles`).
 *
 * Usage in routes/web.php:
 *   Route::middleware(['auth', EnsureModuleAccess::class])
 *       ->prefix('users')->name('users.')->group(...)
 *
 * The middleware extracts the module from the first URL segment,
 * normalises it (replacing `_` with `-` and lower-casing), and looks
 * it up in the `modules` table. If the route prefix does not match
 * any registered module (e.g. `/settings`, `/dashboard`), the request
 * is allowed through — unless one of the hard rules above applies.
 */
class EnsureModuleAccess
{
    /**
     * Modules reserved to users acting as superusuario. Assigning them
     * to any other role through the roles module does not grant access.
     *
     * @var list<string>
     */
    private const SUPERUSER_ONLY_MODULES = ['roles', 'permissions', 'modules'];

    /**
     * Modules explicitly disallowed for specific non-superuser active roles,
     * regardless of any legacy assignment in `roles_modules`.
     *
     * @var array<string, list<string>>
     */
    private const ROLE_EXCLUDED_MODULES = [
        'doctor' => ['staff-attendance'],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();
        $isSuperuser = $activeRole?->slug === Role::SUPERUSER_SLUG;

        $firstSegment = strtolower((string) $request->segment(1));

        if ($firstSegment === '') {
            return $next($request);
        }

        if ($firstSegment === 'dashboard') {
            $moduleSegment = strtolower((string) $request->segment(3));

            if ($moduleSegment === '') {
                return $next($request);
            }

            $urlSegment = $moduleSegment;
        } else {
            $urlSegment = $firstSegment;
        }

        $normalizedSegment = str_replace('_', '-', $urlSegment);

        // Placeholder (unimplemented) modules are superusuario-only:
        // they are not registered as assignable modules.
        if (isset(PlaceholderModuleController::MODULES[$normalizedSegment])) {
            if ($isSuperuser) {
                return $next($request);
            }

            abort(403, 'No tienes acceso a este módulo.');
        }

        // System administration modules are superusuario-only,
        // regardless of any module assignment made in the roles module.
        if (in_array($normalizedSegment, self::SUPERUSER_ONLY_MODULES, true)) {
            if ($isSuperuser) {
                return $next($request);
            }

            abort(403, 'No tienes acceso a este módulo.');
        }

        if ($isSuperuser) {
            return $next($request);
        }

        $activeRoleSlug = $activeRole?->slug;

        if (
            $activeRoleSlug !== null
            && in_array($normalizedSegment, self::ROLE_EXCLUDED_MODULES[$activeRoleSlug] ?? [], true)
        ) {
            abort(403, 'No tienes acceso a este módulo.');
        }

        // Build a normalised lookup: `medicalespecialties` →
        // `medical-Especialties` and `medical_especialties` →
        // `medical_especialties`. The first match wins; the request is
        // allowed through if no module matches (e.g. `/settings`,
        // `/dashboard`, `/login`).
        $candidates = array_unique(array_filter([
            $urlSegment,
            $normalizedSegment,
        ]));

        $matchedModuleName = null;
        foreach ($candidates as $candidate) {
            $exists = Module::query()->where('name', $candidate)->exists();
            if ($exists) {
                $matchedModuleName = $candidate;
                break;
            }
        }

        if ($matchedModuleName === null) {
            if ($firstSegment === 'dashboard') {
                abort(403, 'No tienes acceso a este módulo.');
            }

            return $next($request);
        }

        // Use the active role's modules, not the union of every role
        // the user has. This is what makes the "active role" semantic
        // actually take effect.
        $userModuleNames = $activeRole?->modules()->pluck('name')->all() ?? [];

        if (! in_array($matchedModuleName, $userModuleNames, true)) {
            $this->auditDeniedBookingIfPresent($request, $user, $matchedModuleName);

            abort(403, 'No tienes acceso a este módulo.');
        }

        return $next($request);
    }

    private function auditDeniedBookingIfPresent(Request $request, User $user, string $moduleName): void
    {
        $rawBooking = $request->route('booking');
        $booking = match (true) {
            $rawBooking instanceof AppointmentBooking => $rawBooking,
            is_numeric($rawBooking) => AppointmentBooking::query()->find((int) $rawBooking),
            default => null,
        };

        if ($booking === null) {
            return;
        }

        $action = (string) ($request->route()?->getName() ?? $request->method());
        app(AppointmentBookingAuditServiceInterface::class)->recordDeniedAccess(
            booking: $booking,
            actor: $user,
            action: $action,
            reason: "Acceso denegado al módulo {$moduleName} para el rol activo.",
            source: str_replace('-', '_', $moduleName),
        );
    }
}
