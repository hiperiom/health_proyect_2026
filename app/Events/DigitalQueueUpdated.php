<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DigitalQueueUpdated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly ?int $healthCenterId,
        public readonly ?int $ambulatoryId,
        public readonly ?string $appointmentDate,
        public readonly int $bookingId,
        public readonly string $eventType,
        public readonly string $occurredAt,
    ) {}
}
