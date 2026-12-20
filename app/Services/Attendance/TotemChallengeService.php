<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\TotemChallengeServiceInterface;
use App\Models\StaffAttendanceChallenge;
use App\Models\User;
use Illuminate\Support\Str;

final readonly class TotemChallengeService implements TotemChallengeServiceInterface
{
    public function issueChallenge(
        User $actor,
        string $totemCode,
        string $serviceArea,
        ?int $healthCenterId,
        ?int $ambulatoryId,
        ?string $serverIp,
        int $ttlSeconds = 45,
    ): StaffAttendanceChallenge {
        $now = now();

        return StaffAttendanceChallenge::query()->create([
            'challenge_uuid' => (string) Str::uuid(),
            'nonce' => bin2hex(random_bytes(32)),
            'totem_code' => strtoupper(trim($totemCode)),
            'service_area' => trim($serviceArea),
            'health_center_id' => $healthCenterId,
            'ambulatory_id' => $ambulatoryId,
            'issued_by_user_id' => $actor->id,
            'issued_at' => $now,
            'expires_at' => $now->copy()->addSeconds($ttlSeconds),
            'issued_ip' => $serverIp,
        ]);
    }
}
