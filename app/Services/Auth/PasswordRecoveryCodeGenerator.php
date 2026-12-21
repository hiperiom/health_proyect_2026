<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\PasswordRecoveryCodeGeneratorInterface;
use Illuminate\Support\Str;

class PasswordRecoveryCodeGenerator implements PasswordRecoveryCodeGeneratorInterface
{
    public function generateCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function hashCode(string $email, string $code): string
    {
        $normalizedEmail = Str::lower(trim($email));

        return hash_hmac('sha256', $normalizedEmail.'|'.$code, (string) config('app.key'));
    }

    public function verifyCode(string $email, string $code, string $hash): bool
    {
        return hash_equals($hash, $this->hashCode($email, $code));
    }

    public function generateVerificationToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public function hashVerificationToken(string $token): string
    {
        return hash_hmac('sha256', $token, (string) config('app.key'));
    }

    public function maskEmail(string $email): string
    {
        $normalized = Str::lower(trim($email));

        if (! str_contains($normalized, '@')) {
            return '***';
        }

        [$local, $domain] = explode('@', $normalized, 2);

        $firstChar = mb_substr($local, 0, 1);

        return $firstChar.'***@'.$domain;
    }
}
