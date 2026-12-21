<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Contracts\AppointmentNotificationServiceInterface;
use App\Enums\AppointmentBookingStatus;
use App\Enums\AppointmentNotificationEvent;
use App\Enums\RelativeDelegationStatus;
use App\Enums\RelativeManagementMode;
use App\Models\AppointmentBooking;
use App\Models\PatientRelative;
use App\Models\User;
use App\Notifications\AppointmentNotification;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AppointmentNotificationService implements AppointmentNotificationServiceInterface
{
    public function resolveRecipients(AppointmentBooking $booking): Collection
    {
        $recipientIds = [];

        if ($booking->patient_user_id !== null) {
            $patient = User::query()
                ->select(['id', 'is_dependent_account'])
                ->find($booking->patient_user_id);

            if ($patient !== null && ! $patient->is_dependent_account) {
                $recipientIds[] = (int) $patient->id;
            }

            $guardianIds = PatientRelative::query()
                ->where('relative_user_id', $booking->patient_user_id)
                ->where('delegation_status', RelativeDelegationStatus::Active->value)
                ->whereIn('management_mode', [
                    RelativeManagementMode::MinorDependent->value,
                    RelativeManagementMode::DelegatedAdult->value,
                ])
                ->pluck('user_id')
                ->all();

            foreach ($guardianIds as $guardianId) {
                $recipientIds[] = (int) $guardianId;
            }
        }

        if ($booking->booked_by_user_id !== null) {
            $bookedById = (int) $booking->booked_by_user_id;

            if ($bookedById === (int) $booking->patient_user_id) {
                $recipientIds[] = $bookedById;
            } else {
                $bookedBy = User::query()->with('roles:id,slug')->find($bookedById);

                if ($bookedBy !== null && $bookedBy->roles->contains('slug', 'paciente')) {
                    $recipientIds[] = $bookedById;
                }
            }
        }

        $uniqueIds = array_values(array_unique(array_filter($recipientIds, static fn (int $id): bool => $id > 0)));

        if ($uniqueIds === []) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $uniqueIds)
            ->get()
            ->unique('id')
            ->values();
    }

    public function notifyEvent(
        AppointmentBooking $booking,
        AppointmentNotificationEvent $event,
        array $context = [],
    ): void {
        $bookingId = $booking->id;

        DB::afterCommit(function () use ($bookingId, $event, $context): void {
            $freshBooking = AppointmentBooking::query()
                ->with(['patient:id,name,email,is_dependent_account', 'specialty:id,name', 'doctor.user:id,name', 'ambulatory:id,name', 'healthCenter:id,name'])
                ->find($bookingId);

            if ($freshBooking === null) {
                return;
            }

            $recipients = $this->resolveRecipients($freshBooking);

            foreach ($recipients as $recipient) {
                try {
                    $recipient->notify(new AppointmentNotification($freshBooking, $event, $context));
                } catch (\Throwable $exception) {
                    Log::warning('notifications.appointment_dispatch_failed', [
                        'booking_id' => $freshBooking->id,
                        'event' => $event->value,
                        'user_id' => $recipient->id,
                        'message' => $exception->getMessage(),
                    ]);
                }
            }
        });
    }

    public function sendUpcomingReminders(): array
    {
        $timezone = (string) config('app.clinic_timezone', 'America/Caracas');
        $nowLocal = CarbonImmutable::now($timezone);
        $minDate = $nowLocal->toDateString();
        $maxDate = $nowLocal->addDays(3)->toDateString();

        $candidates = AppointmentBooking::query()
            ->where('status', AppointmentBookingStatus::Confirmed->value)
            ->whereNotNull('appointment_date')
            ->whereDate('appointment_date', '>=', $minDate)
            ->whereDate('appointment_date', '<=', $maxDate)
            ->where(function ($query): void {
                $query->whereNull('reminder_48h_sent_at')
                    ->orWhereNull('reminder_24h_sent_at');
            })
            ->get();

        $sent48h = 0;
        $sent24h = 0;

        foreach ($candidates as $booking) {
            if ($booking->appointment_date === null) {
                continue;
            }

            $timeString = trim((string) ($booking->appointment_time ?? ''));
            $normalizedTime = $timeString !== '' ? substr($timeString, 0, 5) : '08:00';
            $startsAt = CarbonImmutable::parse(
                $booking->appointment_date->toDateString().' '.$normalizedTime,
                $timezone,
            );
            $hoursUntil = $nowLocal->diffInMinutes($startsAt, false) / 60.0;

            if ($hoursUntil > 0 && $hoursUntil <= 24.0 && $booking->reminder_24h_sent_at === null) {
                $claimed = AppointmentBooking::query()
                    ->whereKey($booking->id)
                    ->whereNull('reminder_24h_sent_at')
                    ->update(['reminder_24h_sent_at' => now()]);

                if ($claimed === 1) {
                    $this->notifyEvent($booking, AppointmentNotificationEvent::Reminder24h);
                    $sent24h += 1;
                }

                continue;
            }

            if ($hoursUntil > 24.0 && $hoursUntil <= 48.0 && $booking->reminder_48h_sent_at === null) {
                $claimed = AppointmentBooking::query()
                    ->whereKey($booking->id)
                    ->whereNull('reminder_48h_sent_at')
                    ->update(['reminder_48h_sent_at' => now()]);

                if ($claimed === 1) {
                    $this->notifyEvent($booking, AppointmentNotificationEvent::Reminder48h);
                    $sent48h += 1;
                }
            }
        }

        return [
            'sent_48h' => $sent48h,
            'sent_24h' => $sent24h,
        ];
    }

    public function formatForUser(User $user, int $limit = 15): array
    {
        $notifications = $user->notifications()
            ->latest()
            ->limit($limit)
            ->get();

        $unreadCount = (int) $user->unreadNotifications()->count();

        return [
            'unreadCount' => $unreadCount,
            'items' => $notifications
                ->map(fn (DatabaseNotification $notification): array => $this->formatNotification($notification))
                ->values()
                ->all(),
            'push' => [
                'configured' => AppointmentNotification::isWebPushConfigured(),
                'vapidPublicKey' => (string) config('services.webpush.vapid_public_key', ''),
                'hasSubscription' => $user->pushSubscriptions()->exists(),
            ],
        ];
    }

    public function formatNotification(DatabaseNotification $notification): array
    {
        /** @var array<string, mixed> $data */
        $data = is_array($notification->data) ? $notification->data : [];

        return [
            'id' => (string) $notification->id,
            'event' => (string) ($data['event'] ?? 'approved'),
            'bookingId' => isset($data['booking_id']) ? (int) $data['booking_id'] : null,
            'bookingCode' => isset($data['booking_code']) ? (string) $data['booking_code'] : null,
            'modality' => isset($data['modality']) ? (string) $data['modality'] : null,
            'title' => (string) ($data['title'] ?? 'Notificación de cita'),
            'detail' => (string) ($data['detail'] ?? ''),
            'beneficiaryName' => isset($data['beneficiary_name']) ? (string) $data['beneficiary_name'] : null,
            'isForRelative' => (bool) ($data['is_for_relative'] ?? false),
            'appointmentDate' => isset($data['appointment_date']) ? (string) $data['appointment_date'] : null,
            'appointmentTime' => isset($data['appointment_time']) ? (string) $data['appointment_time'] : null,
            'doctorName' => isset($data['doctor_name']) ? (string) $data['doctor_name'] : null,
            'specialtyName' => isset($data['specialty_name']) ? (string) $data['specialty_name'] : null,
            'actionUrl' => (string) ($data['action_url'] ?? '/patient-dashboard'),
            'icon' => (string) ($data['icon'] ?? 'calendar-check'),
            'tone' => (string) ($data['tone'] ?? 'primary'),
            'readAt' => $notification->read_at?->toIso8601String(),
            'createdAt' => $notification->created_at?->toIso8601String(),
            'timeAgo' => $notification->created_at?->locale('es')->diffForHumans() ?? '',
        ];
    }
}
