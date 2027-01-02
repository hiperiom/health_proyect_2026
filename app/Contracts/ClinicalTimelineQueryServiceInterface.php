<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

interface ClinicalTimelineQueryServiceInterface
{
    /**
     * Retrieve the role-scoped longitudinal clinical timeline payload.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function getTimelinePayload(User $actor, ?int $recordId = null, array $filters = []): array;

    /**
     * Search accessible patient medical records for the timeline selector.
     *
     * @return list<array<string, mixed>>
     */
    public function searchPatients(User $actor, string $query): array;
}
