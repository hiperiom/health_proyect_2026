<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\AppointmentBooking;
use App\Models\AppointmentBookingStatusHistory;
use App\Models\User;

interface AppointmentBookingAuditServiceInterface
{
    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        AppointmentBooking $booking,
        string $eventType,
        ?User $actor = null,
        ?string $fromStatus = null,
        ?string $toStatus = null,
        ?string $notes = null,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
        ?string $source = null,
        ?string $actionCategory = null,
    ): AppointmentBookingStatusHistory;

    public function recordDetailsViewed(
        AppointmentBooking $booking,
        User $actor,
        string $source = 'assistance_dashboard',
    ): AppointmentBookingStatusHistory;

    public function recordDeniedAccess(
        AppointmentBooking $booking,
        ?User $actor,
        string $action,
        string $reason,
        string $source = 'assistance_dashboard',
    ): AppointmentBookingStatusHistory;

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordRejectedAction(
        AppointmentBooking $booking,
        ?User $actor,
        string $action,
        string $reason,
        array $metadata = [],
        string $source = 'assistance_dashboard',
    ): AppointmentBookingStatusHistory;

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordModelEvent(
        AppointmentBooking $booking,
        string $eventType,
        array $oldValues = [],
        array $newValues = [],
        ?string $notes = null,
    ): ?AppointmentBookingStatusHistory;

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutObserverAudit(int $bookingId, callable $callback): mixed;

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withoutCreationObserverAudit(callable $callback): mixed;

    public function isObserverSuppressed(int $bookingId): bool;

    public function isCreationObserverSuppressed(): bool;

    /**
     * @return array{label: string, category: string, tone: 'neutral'|'warning'|'primary'|'success'|'danger'}
     */
    public function describeEvent(string $eventType, ?string $toStatus = null): array;

    /**
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     * @return list<array{field: string, label: string, before: string|null, after: string|null}>
     */
    public function formatDiffChanges(?array $oldValues, ?array $newValues): array;

    public function formatSourceLabel(?string $source): string;

    public function formatRoleLabel(?string $roleSlug): ?string;
}
