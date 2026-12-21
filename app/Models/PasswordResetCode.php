<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $email
 * @property string $code_hash
 * @property string|null $verification_token_hash
 * @property int $attempts
 * @property int $max_attempts
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $resend_available_at
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $verification_expires_at
 * @property CarbonImmutable|null $used_at
 * @property string|null $requested_ip
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User|null $user
 */
#[Fillable([
    'user_id',
    'email',
    'code_hash',
    'verification_token_hash',
    'attempts',
    'max_attempts',
    'expires_at',
    'resend_available_at',
    'verified_at',
    'verification_expires_at',
    'used_at',
    'requested_ip',
])]
#[Hidden([
    'code_hash',
    'verification_token_hash',
])]
class PasswordResetCode extends Model
{
    /**
     * Default model attributes matching database defaults.
     *
     * @var array<string, int>
     */
    protected $attributes = [
        'attempts' => 0,
        'max_attempts' => 5,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'expires_at' => 'immutable_datetime',
            'resend_available_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'verification_expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
        ];
    }

    /**
     * The user that requested the password reset code.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isUsed(): bool
    {
        return $this->used_at !== null;
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null && $this->verification_token_hash !== null;
    }

    public function isVerificationExpired(): bool
    {
        return $this->verification_expires_at === null || $this->verification_expires_at->isPast();
    }

    public function hasExceededAttempts(): bool
    {
        return $this->attempts >= $this->max_attempts;
    }

    public function canResend(): bool
    {
        return $this->remainingCooldownSeconds() === 0;
    }

    public function remainingCooldownSeconds(): int
    {
        return max(0, $this->resend_available_at->getTimestamp() - now()->getTimestamp());
    }

    public function remainingAttempts(): int
    {
        return max(0, $this->max_attempts - $this->attempts);
    }
}
