<?php

declare(strict_types=1);

namespace App\Contracts;

interface PasswordRecoveryCodeGeneratorInterface
{
    public function generateCode(): string;

    public function hashCode(string $email, string $code): string;

    public function verifyCode(string $email, string $code, string $hash): bool;

    public function generateVerificationToken(): string;

    public function hashVerificationToken(string $token): string;

    public function maskEmail(string $email): string;
}
