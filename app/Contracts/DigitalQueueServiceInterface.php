<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

interface DigitalQueueServiceInterface
{
    /**
     * @return array{
     *     activeTicket: array<string, mixed>|null,
     *     waitingQueue: list<array<string, mixed>>,
     *     recentHistory: list<array<string, mixed>>,
     *     stats: array{
     *         waitingCount: int,
     *         deferredCount: int,
     *         averageWaitMinutes: int,
     *         attendedTodayCount: int
     *     },
     *     availableSpecialties: list<string>,
     *     facilityContext: array{
     *         healthCenterName: string|null,
     *         branchName: string|null
     *     },
     *     selectedDate: string,
     *     serverTimestamp: string
     * }
     */
    public function getBoardState(User $actor, ?string $date = null): array;

    public function resolveStreamChannel(User $actor): string;
}
