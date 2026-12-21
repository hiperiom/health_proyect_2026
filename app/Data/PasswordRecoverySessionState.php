<?php

declare(strict_types=1);

namespace App\Data;

final readonly class PasswordRecoverySessionState
{
    public function __construct(
        public string $step,
        public ?string $email = null,
        public ?string $maskedEmail = null,
        public ?int $resendAvailableAtTimestamp = null,
        public int $expiresInMinutes = 15,
        public ?string $verificationToken = null,
    ) {}

    public function cooldownSeconds(): int
    {
        if ($this->resendAvailableAtTimestamp === null) {
            return 0;
        }

        return max(0, $this->resendAvailableAtTimestamp - now()->getTimestamp());
    }
}
