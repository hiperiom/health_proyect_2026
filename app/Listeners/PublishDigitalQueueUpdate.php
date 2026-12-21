<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\DigitalQueueUpdated;
use Illuminate\Support\Facades\Redis;

class PublishDigitalQueueUpdate
{
    public function handle(DigitalQueueUpdated $event): void
    {
        $payload = json_encode([
            'bookingId' => $event->bookingId,
            'healthCenterId' => $event->healthCenterId,
            'ambulatoryId' => $event->ambulatoryId,
            'appointmentDate' => $event->appointmentDate,
            'eventType' => $event->eventType,
            'occurredAt' => $event->occurredAt,
        ], JSON_UNESCAPED_UNICODE);

        if ($payload === false) {
            return;
        }

        try {
            $connection = Redis::connection('default');
            $connection->publish('digital-queue:all', $payload);

            if ($event->healthCenterId !== null) {
                $connection->publish("digital-queue:center:{$event->healthCenterId}", $payload);
            }
        } catch (\Throwable) {
            // Gracefully ignore Redis unavailability (e.g. non-Redis test drivers)
        }
    }
}
