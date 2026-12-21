<?php

namespace App\Http\Controllers\HealthCenters;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LegacyInfrastructureRedirectController extends Controller
{
    public function branches(Request $request): RedirectResponse
    {
        $this->authorizeLegacy($request, 'ambulatories.read');

        $params = array_filter([
            'tab' => 'branches',
            'health_center_id' => $request->query('health_center_id'),
            'search' => $request->query('search'),
            'status' => $request->query('status'),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return to_route('health-centers.index', $params);
    }

    public function hospitalRooms(Request $request): RedirectResponse
    {
        $this->authorizeLegacy($request, 'hospital-rooms.read');

        $params = array_filter([
            'tab' => 'spaces',
            'space_type' => 'room',
            'search' => $request->query('search'),
            'status' => $request->query('status'),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return to_route('health-centers.index', $params);
    }

    public function consultingRooms(Request $request): RedirectResponse
    {
        $this->authorizeLegacy($request, 'consulting-rooms.read');

        $params = array_filter([
            'tab' => 'spaces',
            'space_type' => 'office',
            'search' => $request->query('search'),
            'status' => $request->query('status'),
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        return to_route('health-centers.index', $params);
    }

    private function authorizeLegacy(Request $request, string $legacyPermission): void
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            abort(403, 'No tienes acceso a este módulo.');
        }

        $activeRole = $user->activeRole ?? $user->primaryRole();
        if ($activeRole?->slug === Role::SUPERUSER_SLUG) {
            return;
        }

        $permissions = $user->permissionSlugs();

        if (
            in_array('health-centers.read', $permissions, true)
            || in_array($legacyPermission, $permissions, true)
        ) {
            return;
        }

        abort(403, 'No tienes acceso a este módulo.');
    }
}
