<?php

namespace App\Contracts;

interface ClinicalTimelineQueryServiceInterface
{
    /**
     * Retrieve the full vertical clinical timeline payload for the selected
     * patient's Electronic Health Record (or the latest active record if none specified).
     *
     * @return array<string, mixed>
     */
    public function getTimelinePayload(?int $recordId = null): array;
}
