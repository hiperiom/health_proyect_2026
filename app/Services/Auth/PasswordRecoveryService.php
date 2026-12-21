<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\PasswordRecoveryCodeGeneratorInterface;
use App\Contracts\PasswordRecoveryServiceInterface;
use App\Data\PasswordRecoverySessionState;
use App\Enums\UserStatus;
use App\Models\PasswordResetCode;
use App\Models\User;
use App\Notifications\PasswordResetCodeNotification;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordRecoveryService implements PasswordRecoveryServiceInterface
{
    public function __construct(
        private readonly PasswordRecoveryCodeGeneratorInterface $codeGenerator,
    ) {}

    public function requestResetCode(string $email, ?string $ipAddress = null): PasswordRecoverySessionState
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $maskedEmail = $this->codeGenerator->maskEmail($normalizedEmail);
        $defaultResendAt = now()->addSeconds(self::RESEND_COOLDOWN_SECONDS)->getTimestamp();

        $resendAvailableAt = DB::transaction(function () use ($normalizedEmail, $maskedEmail, $ipAddress, $defaultResendAt): int {
            /** @var User|null $user */
            $user = User::query()
                ->where('email', $normalizedEmail)
                ->lockForUpdate()
                ->first();

            if (! $this->isEligibleForRecovery($user)) {
                Log::channel('security')->info('auth.password_recovery_ignored', [
                    'email_masked' => $maskedEmail,
                    'ip' => $ipAddress,
                ]);

                return $defaultResendAt;
            }

            /** @var PasswordResetCode|null $activeRecord */
            $activeRecord = PasswordResetCode::query()
                ->where('email', $normalizedEmail)
                ->whereNull('used_at')
                ->whereNull('verified_at')
                ->where('expires_at', '>', now())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($activeRecord !== null && ! $activeRecord->canResend()) {
                return $activeRecord->resend_available_at->getTimestamp();
            }

            return $this->issueFreshCode($user, $normalizedEmail, $maskedEmail, $ipAddress);
        });

        return new PasswordRecoverySessionState(
            step: 'verify',
            email: $normalizedEmail,
            maskedEmail: $maskedEmail,
            resendAvailableAtTimestamp: $resendAvailableAt,
            expiresInMinutes: self::CODE_EXPIRATION_MINUTES,
        );
    }

    public function resendResetCode(
        string $email,
        ?string $ipAddress = null,
        ?int $sessionResendAvailableAt = null,
    ): PasswordRecoverySessionState {
        $normalizedEmail = $this->normalizeEmail($email);
        $maskedEmail = $this->codeGenerator->maskEmail($normalizedEmail);
        $defaultResendAt = now()->addSeconds(self::RESEND_COOLDOWN_SECONDS)->getTimestamp();

        /** @var array{resend_at: int|null, error: string|null} $result */
        $result = DB::transaction(function () use ($normalizedEmail, $maskedEmail, $ipAddress, $sessionResendAvailableAt, $defaultResendAt): array {
            $sessionRemaining = $sessionResendAvailableAt !== null
                ? max(0, $sessionResendAvailableAt - now()->getTimestamp())
                : 0;

            /** @var User|null $user */
            $user = User::query()
                ->where('email', $normalizedEmail)
                ->lockForUpdate()
                ->first();

            $dbRemaining = 0;

            if ($this->isEligibleForRecovery($user)) {
                /** @var PasswordResetCode|null $activeRecord */
                $activeRecord = PasswordResetCode::query()
                    ->where('email', $normalizedEmail)
                    ->whereNull('used_at')
                    ->whereNull('verified_at')
                    ->where('expires_at', '>', now())
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if ($activeRecord !== null) {
                    $dbRemaining = $activeRecord->remainingCooldownSeconds();
                }
            }

            $remaining = max($sessionRemaining, $dbRemaining);

            if ($remaining > 0) {
                return [
                    'resend_at' => null,
                    'error' => "Debes esperar {$remaining} segundos antes de solicitar un nuevo código.",
                ];
            }

            if (! $this->isEligibleForRecovery($user)) {
                Log::channel('security')->info('auth.password_recovery_resend_ignored', [
                    'email_masked' => $maskedEmail,
                    'ip' => $ipAddress,
                ]);

                return [
                    'resend_at' => $defaultResendAt,
                    'error' => null,
                ];
            }

            return [
                'resend_at' => $this->issueFreshCode($user, $normalizedEmail, $maskedEmail, $ipAddress),
                'error' => null,
            ];
        });

        if ($result['error'] !== null) {
            throw ValidationException::withMessages([
                'otp_code' => $result['error'],
            ]);
        }

        return new PasswordRecoverySessionState(
            step: 'verify',
            email: $normalizedEmail,
            maskedEmail: $maskedEmail,
            resendAvailableAtTimestamp: $result['resend_at'],
            expiresInMinutes: self::CODE_EXPIRATION_MINUTES,
        );
    }

    public function verifyResetCode(string $email, string $code, ?string $ipAddress = null): PasswordRecoverySessionState
    {
        $normalizedEmail = $this->normalizeEmail($email);
        $maskedEmail = $this->codeGenerator->maskEmail($normalizedEmail);
        $cleanCode = preg_replace('/\D+/', '', $code) ?? '';

        /** @var array{state: PasswordRecoverySessionState|null, error: string|null} $result */
        $result = DB::transaction(function () use ($normalizedEmail, $maskedEmail, $cleanCode, $ipAddress): array {
            /** @var PasswordResetCode|null $record */
            $record = PasswordResetCode::query()
                ->with('user')
                ->where('email', $normalizedEmail)
                ->whereNull('used_at')
                ->whereNull('verified_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($record === null || ! $this->isEligibleForRecovery($record->user)) {
                Log::channel('security')->warning('auth.password_recovery_code_missing', [
                    'email_masked' => $maskedEmail,
                    'ip' => $ipAddress,
                ]);

                return [
                    'state' => null,
                    'error' => 'El código de verificación no es válido o ha expirado. Solicita un nuevo código.',
                ];
            }

            if ($record->isExpired()) {
                $record->forceFill(['used_at' => now()])->save();

                return [
                    'state' => null,
                    'error' => 'El código de verificación ha expirado. Solicita un nuevo código para continuar.',
                ];
            }

            if ($record->hasExceededAttempts()) {
                $record->forceFill(['used_at' => now()])->save();

                return [
                    'state' => null,
                    'error' => 'Has superado el máximo de intentos permitidos. Solicita un nuevo código de verificación.',
                ];
            }

            if (! $this->codeGenerator->verifyCode($normalizedEmail, $cleanCode, $record->code_hash)) {
                $record->attempts += 1;
                $exceeded = $record->hasExceededAttempts();

                if ($exceeded) {
                    $record->used_at = now();
                }

                $record->save();

                Log::channel('security')->warning('auth.password_recovery_code_failed', [
                    'user_id' => $record->user_id,
                    'email_masked' => $maskedEmail,
                    'attempts' => $record->attempts,
                    'ip' => $ipAddress,
                ]);

                $remaining = $record->remainingAttempts();
                $message = $exceeded
                    ? 'Has superado el máximo de intentos permitidos. Solicita un nuevo código de verificación.'
                    : ($remaining === 1
                        ? 'Código incorrecto. Te queda 1 intento antes de bloquear este código.'
                        : "Código incorrecto. Te quedan {$remaining} intentos.");

                return [
                    'state' => null,
                    'error' => $message,
                ];
            }

            $plainToken = $this->codeGenerator->generateVerificationToken();

            $record->forceFill([
                'verification_token_hash' => $this->codeGenerator->hashVerificationToken($plainToken),
                'verified_at' => now(),
                'verification_expires_at' => now()->addMinutes(self::VERIFICATION_EXPIRATION_MINUTES),
            ])->save();

            Log::channel('security')->info('auth.password_recovery_code_verified', [
                'user_id' => $record->user_id,
                'email_masked' => $maskedEmail,
                'ip' => $ipAddress,
            ]);

            return [
                'state' => new PasswordRecoverySessionState(
                    step: 'reset',
                    email: $normalizedEmail,
                    maskedEmail: $maskedEmail,
                    resendAvailableAtTimestamp: null,
                    expiresInMinutes: self::VERIFICATION_EXPIRATION_MINUTES,
                    verificationToken: $plainToken,
                ),
                'error' => null,
            ];
        });

        if ($result['error'] !== null || $result['state'] === null) {
            throw ValidationException::withMessages([
                'otp_code' => $result['error'] ?? 'El código de verificación no es válido.',
            ]);
        }

        return $result['state'];
    }

    public function resetPassword(
        string $email,
        string $verificationToken,
        string $newPassword,
        ?string $ipAddress = null,
    ): User {
        $normalizedEmail = $this->normalizeEmail($email);
        $maskedEmail = $this->codeGenerator->maskEmail($normalizedEmail);
        $tokenHash = $this->codeGenerator->hashVerificationToken($verificationToken);

        /** @var array{user: User|null, error: string|null} $result */
        $result = DB::transaction(function () use ($normalizedEmail, $maskedEmail, $tokenHash, $newPassword, $ipAddress): array {
            /** @var PasswordResetCode|null $record */
            $record = PasswordResetCode::query()
                ->with('user')
                ->where('email', $normalizedEmail)
                ->where('verification_token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (
                $record === null
                || $record->isUsed()
                || ! $record->isVerified()
                || $record->isVerificationExpired()
                || ! $this->isEligibleForRecovery($record->user)
            ) {
                return [
                    'user' => null,
                    'error' => 'Tu verificación ha expirado o ya fue utilizada. Solicita un nuevo código para continuar.',
                ];
            }

            /** @var User $user */
            $user = $record->user;

            if (Hash::check($newPassword, (string) $user->password)) {
                return [
                    'user' => null,
                    'error' => 'La nueva contraseña debe ser diferente a tu contraseña actual.',
                ];
            }

            $user->forceFill([
                'password' => $newPassword,
                'password_updated' => true,
                'remember_token' => Str::random(60),
            ])->save();

            $now = now();

            PasswordResetCode::query()
                ->where(function ($query) use ($user, $normalizedEmail): void {
                    $query->where('user_id', $user->id)
                        ->orWhere('email', $normalizedEmail);
                })
                ->whereNull('used_at')
                ->update([
                    'used_at' => $now,
                    'verification_token_hash' => null,
                    'updated_at' => $now,
                ]);

            $resetTable = (string) config('auth.passwords.users.table', 'password_reset_tokens');

            if (Schema::hasTable($resetTable)) {
                DB::table($resetTable)
                    ->where('email', $normalizedEmail)
                    ->delete();
            }

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')
                    ->where('user_id', $user->id)
                    ->delete();
            }

            DB::afterCommit(static function () use ($user): void {
                event(new PasswordReset($user));
            });

            Log::channel('security')->info('auth.password_recovery_completed', [
                'user_id' => $user->id,
                'email_masked' => $maskedEmail,
                'ip' => $ipAddress,
            ]);

            return [
                'user' => $user,
                'error' => null,
            ];
        });

        if ($result['error'] !== null || $result['user'] === null) {
            throw ValidationException::withMessages([
                'password' => $result['error'] ?? 'No se pudo restablecer la contraseña.',
            ]);
        }

        return $result['user'];
    }

    public function resolveSessionState(
        ?string $email,
        ?string $step,
        ?string $verificationToken,
        ?int $resendAvailableAtTimestamp,
    ): PasswordRecoverySessionState {
        if ($email === null || trim($email) === '' || ! in_array($step, ['verify', 'reset'], true)) {
            return new PasswordRecoverySessionState(
                step: 'request',
                expiresInMinutes: self::CODE_EXPIRATION_MINUTES,
            );
        }

        $normalizedEmail = $this->normalizeEmail($email);
        $maskedEmail = $this->codeGenerator->maskEmail($normalizedEmail);

        if ($step === 'reset') {
            if ($verificationToken === null || trim($verificationToken) === '') {
                return new PasswordRecoverySessionState(
                    step: 'request',
                    expiresInMinutes: self::CODE_EXPIRATION_MINUTES,
                );
            }

            $tokenHash = $this->codeGenerator->hashVerificationToken($verificationToken);

            /** @var PasswordResetCode|null $record */
            $record = PasswordResetCode::query()
                ->with('user')
                ->where('email', $normalizedEmail)
                ->where('verification_token_hash', $tokenHash)
                ->first();

            if (
                $record === null
                || $record->isUsed()
                || ! $record->isVerified()
                || $record->isVerificationExpired()
                || ! $this->isEligibleForRecovery($record->user)
            ) {
                return new PasswordRecoverySessionState(
                    step: 'request',
                    expiresInMinutes: self::CODE_EXPIRATION_MINUTES,
                );
            }

            return new PasswordRecoverySessionState(
                step: 'reset',
                email: $normalizedEmail,
                maskedEmail: $maskedEmail,
                resendAvailableAtTimestamp: null,
                expiresInMinutes: self::VERIFICATION_EXPIRATION_MINUTES,
                verificationToken: $verificationToken,
            );
        }

        /** @var PasswordResetCode|null $activeRecord */
        $activeRecord = PasswordResetCode::query()
            ->where('email', $normalizedEmail)
            ->whereNull('used_at')
            ->whereNull('verified_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->first();

        $effectiveResendAt = $resendAvailableAtTimestamp;

        if ($activeRecord !== null) {
            $dbResendAt = $activeRecord->resend_available_at->getTimestamp();
            $effectiveResendAt = $effectiveResendAt !== null
                ? max($effectiveResendAt, $dbResendAt)
                : $dbResendAt;
        }

        return new PasswordRecoverySessionState(
            step: 'verify',
            email: $normalizedEmail,
            maskedEmail: $maskedEmail,
            resendAvailableAtTimestamp: $effectiveResendAt,
            expiresInMinutes: self::CODE_EXPIRATION_MINUTES,
        );
    }

    private function issueFreshCode(User $user, string $normalizedEmail, string $maskedEmail, ?string $ipAddress): int
    {
        $now = now();
        $resendAvailableAt = $now->addSeconds(self::RESEND_COOLDOWN_SECONDS);

        PasswordResetCode::query()
            ->where(function ($query) use ($user, $normalizedEmail): void {
                $query->where('user_id', $user->id)
                    ->orWhere('email', $normalizedEmail);
            })
            ->whereNull('used_at')
            ->update([
                'used_at' => $now,
                'verification_token_hash' => null,
                'updated_at' => $now,
            ]);

        $plainCode = $this->codeGenerator->generateCode();

        PasswordResetCode::query()->create([
            'user_id' => $user->id,
            'email' => $normalizedEmail,
            'code_hash' => $this->codeGenerator->hashCode($normalizedEmail, $plainCode),
            'attempts' => 0,
            'max_attempts' => self::MAX_ATTEMPTS,
            'expires_at' => $now->addMinutes(self::CODE_EXPIRATION_MINUTES),
            'resend_available_at' => $resendAvailableAt,
            'requested_ip' => $ipAddress,
        ]);

        DB::afterCommit(static function () use ($user, $plainCode): void {
            $user->notify(new PasswordResetCodeNotification($plainCode, self::CODE_EXPIRATION_MINUTES));
        });

        Log::channel('security')->info('auth.password_recovery_code_sent', [
            'user_id' => $user->id,
            'email_masked' => $maskedEmail,
            'ip' => $ipAddress,
        ]);

        return $resendAvailableAt->getTimestamp();
    }

    private function isEligibleForRecovery(?User $user): bool
    {
        return $user !== null
            && ! $user->is_dependent_account
            && filled($user->email)
            && ($user->status === null || $user->status === UserStatus::Active);
    }

    private function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }
}
