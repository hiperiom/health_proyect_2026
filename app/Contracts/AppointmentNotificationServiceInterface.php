<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Enums\AppointmentNotificationEvent;
use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;

interface AppointmentNotificationServiceInterface
{
    /**
     * Resolve deduplicated patient-facing recipients for an appointment booking.
     *
     * @return Collection<int, User>
     */
    public function resolveRecipients(AppointmentBooking $booking): Collection;

    /**
     * Dispatch an appointment notification event after the active DB transaction commits.
     *
     * @param  array<string, mixed>  $context
     */
    public function notifyEvent(
        AppointmentBooking $booking,
        AppointmentNotificationEvent $event,
        array $context = [],
    ): void;

    /**
     * Send idempotent 48h and 24h upcoming appointment reminders using the clinic timezone.
     *
     * @return array{sent_48h: int, sent_24h: int}
     */
    public function sendUpcomingReminders(): array;

    /**
     * Build the normalized payload for the notification bell UI.
     *
     * @return array{
     *     unreadCount: int,
     *     items: list<array<string, mixed>>,
     *     push: array{configured: bool, vapidPublicKey: string, hasSubscription: bool}
     * }
     */
    public function formatForUser(User $user, int $limit = 15): array;

    /**
     * Format a single stored database notification into its frontend representation.
     *
     * @return array<string, mixed>
     */
    public function formatNotification(DatabaseNotification $notification): array;
}
