<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\StaffAttendanceLog;
use App\Models\User;

interface AttendanceClockServiceInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(
        User $user,
        array $payload,
        ?string $serverIp,
        ?string $userAgent,
    ): StaffAttendanceLog;

    public function appendCorrectionNote(
        User $actor,
        StaffAttendanceLog $originalLog,
        string $note,
        ?string $serverIp,
        ?string $userAgent,
    ): StaffAttendanceLog;
}
