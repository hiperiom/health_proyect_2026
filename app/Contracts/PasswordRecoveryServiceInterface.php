<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\PasswordRecoverySessionState;
use App\Models\User;

interface PasswordRecoveryServiceInterface
{
    public const CODE_EXPIRATION_MINUTES = 15;

    public const VERIFICATION_EXPIRATION_MINUTES = 15;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public function requestResetCode(string $email, ?string $ipAddress = null): PasswordRecoverySessionState;

    public function resendResetCode(string $email, ?string $ipAddress = null, ?int $sessionResendAvailableAt = null): PasswordRecoverySessionState;

    public function verifyResetCode(string $email, string $code, ?string $ipAddress = null): PasswordRecoverySessionState;

    public function resetPassword(string $email, string $verificationToken, string $newPassword, ?string $ipAddress = null): User;

    public function resolveSessionState(
        ?string $email,
        ?string $step,
        ?string $verificationToken,
        ?int $resendAvailableAtTimestamp,
    ): PasswordRecoverySessionState;
}
