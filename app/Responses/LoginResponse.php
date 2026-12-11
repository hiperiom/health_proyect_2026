<?php

namespace App\Responses;

use App\Models\HealthCenter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user && $user->requiresRoleSelection()) {
            return redirect()->route('role.selection');
        }

        if ($user && Schema::hasTable('health_centers') && HealthCenter::query()->where('is_active', true)->exists()) {
            return redirect()->route('facility.selection');
        }

        return redirect()->intended(route('dashboard'));
    }
}
