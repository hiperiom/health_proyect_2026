<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\DeviceEnrollmentServiceInterface;
use App\Exceptions\AttendanceDomainException;
use App\Models\StaffAttendanceDevice;
use App\Models\StaffAttendanceEnrollmentToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final readonly class DeviceEnrollmentService implements DeviceEnrollmentServiceInterface
{
    public function __construct(
        private AttendanceCryptoService $cryptoService,
    ) {}

    /**
     * @return array{
     *     token_record: StaffAttendanceEnrollmentToken,
     *     plain_token: string,
     *     plain_otp: string
     * }
     */
    public function issueToken(
        User $issuer,
        User $targetUser,
        string $staffRoleSlug,
        ?string $serviceArea,
        int $ttlMinutes = 15,
    ): array {
        $plainToken = bin2hex(random_bytes(24));
        $plainOtp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $now = now();

        StaffAttendanceEnrollmentToken::query()
            ->where('user_id', $targetUser->id)
            ->whereNull('consumed_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => $now]);

        $tokenRecord = StaffAttendanceEnrollmentToken::query()->create([
            'user_id' => $targetUser->id,
            'issued_by_user_id' => $issuer->id,
            'token_hash' => hash('sha256', $plainToken),
            'otp_hash' => Hash::make($plainOtp),
            'staff_role_slug' => $staffRoleSlug,
            'service_area' => $serviceArea !== null && trim($serviceArea) !== '' ? trim($serviceArea) : null,
            'expires_at' => $now->copy()->addMinutes($ttlMinutes),
            'attempts' => 0,
            'max_attempts' => 5,
        ]);

        return [
            'token_record' => $tokenRecord,
            'plain_token' => $plainToken,
            'plain_otp' => $plainOtp,
        ];
    }

    public function completeEnrollment(
        User $user,
        string $rawToken,
        string $otp,
        string $publicKeyPem,
        string $pin,
        string $deviceLabel,
        ?string $serverIp,
    ): StaffAttendanceDevice {
        $normalizedPem = $this->cryptoService->validatePublicKeyPem($publicKeyPem);
        $fingerprint = $this->cryptoService->fingerprintPublicKey($normalizedPem);
        $tokenHash = hash('sha256', trim($rawToken));

        $token = StaffAttendanceEnrollmentToken::query()
            ->where('token_hash', $tokenHash)
            ->first();

        if ($token === null) {
            throw new AttendanceDomainException(
                'El token de enrolamiento no existe o es inválido.',
                422,
                'ENROLLMENT_TOKEN_INVALID'
            );
        }

        if ($token->user_id !== $user->id) {
            throw new AttendanceDomainException(
                'Este token de enrolamiento fue emitido para otro colaborador.',
                403,
                'ENROLLMENT_TOKEN_FORBIDDEN'
            );
        }

        if ($token->revoked_at !== null) {
            throw new AttendanceDomainException(
                'Este token de enrolamiento fue revocado. Solicita uno nuevo.',
                422,
                'ENROLLMENT_TOKEN_REVOKED'
            );
        }

        if ($token->consumed_at !== null) {
            throw new AttendanceDomainException(
                'Este token de enrolamiento ya fue utilizado.',
                422,
                'ENROLLMENT_TOKEN_CONSUMED'
            );
        }

        if ($token->expires_at->isPast()) {
            throw new AttendanceDomainException(
                'El token de enrolamiento ha expirado. Solicita uno nuevo a administración.',
                422,
                'ENROLLMENT_TOKEN_EXPIRED'
            );
        }

        if ($token->attempts >= $token->max_attempts) {
            throw new AttendanceDomainException(
                'Se alcanzó el límite de intentos OTP para este token de enrolamiento.',
                423,
                'ENROLLMENT_OTP_LOCKED'
            );
        }

        // Persist OTP attempt count outside the final consumption transaction so failures survive rollback.
        if (! Hash::check(trim($otp), $token->otp_hash)) {
            $token->increment('attempts');
            $remaining = max(0, $token->max_attempts - $token->attempts);

            throw new AttendanceDomainException(
                $remaining > 0
                    ? "Código OTP incorrecto. Te quedan {$remaining} intentos."
                    : 'Código OTP incorrecto. Token bloqueado por demasiados intentos.',
                422,
                'ENROLLMENT_OTP_INVALID',
                ['remaining_attempts' => $remaining]
            );
        }

        return DB::transaction(function () use ($token, $user, $normalizedPem, $fingerprint, $pin, $deviceLabel, $serverIp): StaffAttendanceDevice {
            /** @var StaffAttendanceEnrollmentToken|null $lockedToken */
            $lockedToken = StaffAttendanceEnrollmentToken::query()
                ->whereKey($token->id)
                ->lockForUpdate()
                ->first();

            if ($lockedToken === null || $lockedToken->consumed_at !== null || $lockedToken->revoked_at !== null) {
                throw new AttendanceDomainException(
                    'Este token de enrolamiento ya fue consumido o revocado.',
                    422,
                    'ENROLLMENT_TOKEN_CONSUMED'
                );
            }

            if (StaffAttendanceDevice::query()->where('public_key_fingerprint', $fingerprint)->exists()) {
                throw new AttendanceDomainException(
                    'Esta clave criptográfica ya se encuentra vinculada a un dispositivo registrado.',
                    422,
                    'DUPLICATE_PUBLIC_KEY'
                );
            }

            $now = now();

            $device = StaffAttendanceDevice::query()->create([
                'device_uuid' => (string) Str::uuid(),
                'user_id' => $user->id,
                'device_label' => trim($deviceLabel),
                'public_key_pem' => $normalizedPem,
                'public_key_fingerprint' => $fingerprint,
                'key_algorithm' => 'ECDSA-P256-SHA256',
                'staff_role_slug' => $lockedToken->staff_role_slug,
                'service_area' => $lockedToken->service_area,
                'pin_hash' => Hash::make($pin),
                'pin_failed_attempts' => 0,
                'status' => 'active',
                'enrolled_at' => $now,
                'last_seen_ip' => $serverIp,
            ]);

            $lockedToken->update(['consumed_at' => $now]);

            return $device;
        });
    }

    public function revokeDevice(User $actor, StaffAttendanceDevice $device, string $reason): StaffAttendanceDevice
    {
        if ($device->status === 'revoked') {
            return $device;
        }

        $device->update([
            'status' => 'revoked',
            'revoked_at' => now(),
            'revoked_by_user_id' => $actor->id,
            'revocation_reason' => trim($reason),
        ]);

        return $device->fresh() ?? $device;
    }
}
