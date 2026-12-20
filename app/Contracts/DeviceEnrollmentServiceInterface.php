<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\StaffAttendanceDevice;
use App\Models\StaffAttendanceEnrollmentToken;
use App\Models\User;

interface DeviceEnrollmentServiceInterface
{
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
    ): array;

    public function completeEnrollment(
        User $user,
        string $rawToken,
        string $otp,
        string $publicKeyPem,
        string $pin,
        string $deviceLabel,
        ?string $serverIp,
    ): StaffAttendanceDevice;

    public function revokeDevice(User $actor, StaffAttendanceDevice $device, string $reason): StaffAttendanceDevice;
}
