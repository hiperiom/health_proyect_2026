<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\StaffAttendanceChallenge;
use App\Models\User;

interface TotemChallengeServiceInterface
{
    public function issueChallenge(
        User $actor,
        string $totemCode,
        string $serviceArea,
        ?int $healthCenterId,
        ?int $ambulatoryId,
        ?string $serverIp,
        int $ttlSeconds = 45,
    ): StaffAttendanceChallenge;
}
