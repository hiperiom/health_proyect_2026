<?php

namespace App\Http\Controllers;

use App\Enums\UserStatus;
use App\Models\Module;
use App\Models\Municipality;
use App\Models\Role;
use App\Models\State;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $totalUsers = User::query()->count();
        $activeUsers = User::query()->where('status', UserStatus::Active)->count();
        $totalRoles = Role::query()->count();
        $totalModules = Module::query()->count();
        $totalStates = State::query()->count();
        $totalMunicipalities = Municipality::query()->count();

        $recentUsers = User::query()
            ->with(['roles:id,slug,name,color_class,text_class,icon_svg'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'status' => $user->status?->value,
                'statusLabel' => $user->status?->label(),
                'statusColorClass' => $user->status?->colorClass(),
                'roles' => $user->roles->map(fn (Role $role): array => [
                    'slug' => $role->slug,
                    'name' => $role->name,
                    'color_class' => $role->color_class,
                    'text_class' => $role->text_class,
                    'icon_svg' => $role->icon_svg,
                ])->values()->all(),
                'createdAt' => $user->created_at?->diffForHumans(),
            ])
            ->all();

        return Inertia::render('Dashboard', [
            'metrics' => [
                'totalUsers' => $totalUsers,
                'activeUsers' => $activeUsers,
                'totalRoles' => $totalRoles,
                'totalModules' => $totalModules,
                'totalStates' => $totalStates,
                'totalMunicipalities' => $totalMunicipalities,
            ],
            'recentUsers' => $recentUsers,
        ]);
    }
}
