<?php

namespace App\Responses;

use App\Contracts\RoleRedirectResolverInterface;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    public function __construct(
        protected RoleRedirectResolverInterface $roleRedirect,
    ) {}

    public function toResponse($request): RedirectResponse
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user) {
            return redirect()->intended(route('dashboard'));
        }

        return $this->roleRedirect->redirectAfterLogin($user);
    }
}
