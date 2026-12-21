<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Contracts\PasswordRecoveryServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResendPasswordResetCodeRequest;
use App\Http\Requests\Auth\ResetPasswordWithCodeRequest;
use App\Http\Requests\Auth\SendPasswordResetCodeRequest;
use App\Http\Requests\Auth\VerifyPasswordResetCodeRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PasswordRecoveryController extends Controller
{
    private const SESSION_KEY = 'password_recovery';

    public function __construct(
        private readonly PasswordRecoveryServiceInterface $recoveryService,
    ) {}

    public function show(Request $request): Response
    {
        $session = $request->session()->get(self::SESSION_KEY, []);

        $state = $this->recoveryService->resolveSessionState(
            email: is_string($session['email'] ?? null) ? $session['email'] : null,
            step: is_string($session['step'] ?? null) ? $session['step'] : null,
            verificationToken: is_string($session['verification_token'] ?? null) ? $session['verification_token'] : null,
            resendAvailableAtTimestamp: isset($session['resend_available_at']) ? (int) $session['resend_available_at'] : null,
        );

        if ($state->step === 'request') {
            $request->session()->forget(self::SESSION_KEY);
        }

        return Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
            'step' => $state->step,
            'maskedEmail' => $state->maskedEmail,
            'resendCooldownSeconds' => $state->cooldownSeconds(),
            'expiresInMinutes' => $state->expiresInMinutes,
        ]);
    }

    public function sendCode(SendPasswordResetCodeRequest $request): RedirectResponse
    {
        /** @var array{email: string} $validated */
        $validated = $request->validated();

        $state = $this->recoveryService->requestResetCode(
            email: $validated['email'],
            ipAddress: $request->ip(),
        );

        $request->session()->put(self::SESSION_KEY, [
            'step' => $state->step,
            'email' => $state->email,
            'resend_available_at' => $state->resendAvailableAtTimestamp,
            'verification_token' => null,
        ]);

        return to_route('password.request')->with(
            'status',
            'Si el correo corresponde a una cuenta activa, hemos enviado un código de verificación de 6 dígitos.',
        );
    }

    public function resendCode(ResendPasswordResetCodeRequest $request): RedirectResponse
    {
        $session = $request->session()->get(self::SESSION_KEY, []);
        $email = (string) ($session['email'] ?? '');
        $resendAvailableAt = isset($session['resend_available_at']) ? (int) $session['resend_available_at'] : null;

        $state = $this->recoveryService->resendResetCode(
            email: $email,
            ipAddress: $request->ip(),
            sessionResendAvailableAt: $resendAvailableAt,
        );

        $request->session()->put(self::SESSION_KEY, [
            'step' => $state->step,
            'email' => $state->email,
            'resend_available_at' => $state->resendAvailableAtTimestamp,
            'verification_token' => null,
        ]);

        return to_route('password.request')->with(
            'status',
            'Hemos enviado un nuevo código de verificación a tu correo.',
        );
    }

    public function verifyCode(VerifyPasswordResetCodeRequest $request): RedirectResponse
    {
        /** @var array{otp_code: string} $validated */
        $validated = $request->validated();
        $email = (string) $request->session()->get(self::SESSION_KEY.'.email', '');

        $state = $this->recoveryService->verifyResetCode(
            email: $email,
            code: $validated['otp_code'],
            ipAddress: $request->ip(),
        );

        $request->session()->put(self::SESSION_KEY, [
            'step' => $state->step,
            'email' => $state->email,
            'resend_available_at' => null,
            'verification_token' => $state->verificationToken,
        ]);

        return to_route('password.request');
    }

    public function resetPassword(ResetPasswordWithCodeRequest $request): RedirectResponse
    {
        /** @var array{password: string} $validated */
        $validated = $request->validated();
        $email = (string) $request->session()->get(self::SESSION_KEY.'.email', '');
        $verificationToken = (string) $request->session()->get(self::SESSION_KEY.'.verification_token', '');

        $this->recoveryService->resetPassword(
            email: $email,
            verificationToken: $verificationToken,
            newPassword: $validated['password'],
            ipAddress: $request->ip(),
        );

        $request->session()->forget(self::SESSION_KEY);

        return to_route('login')->with(
            'status',
            'Tu contraseña ha sido restablecida correctamente. Ya puedes iniciar sesión.',
        );
    }

    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return to_route('password.request');
    }
}
