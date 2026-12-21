<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\AppointmentModality;
use App\Enums\AppointmentNotificationEvent;
use App\Models\AppointmentBooking;
use App\Models\User;
use App\Notifications\Channels\WebPushChannel;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppointmentNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly AppointmentBooking $booking,
        public readonly AppointmentNotificationEvent $event,
        public readonly array $context = [],
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        $channels = ['database'];

        if (! $notifiable instanceof User) {
            return $channels;
        }

        if (
            ! $notifiable->is_dependent_account
            && is_string($notifiable->email)
            && filter_var($notifiable->email, FILTER_VALIDATE_EMAIL) !== false
        ) {
            $channels[] = 'mail';
        }

        if (self::isWebPushConfigured() && $notifiable->pushSubscriptions()->exists()) {
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $copy = $this->buildCopy($notifiable);

        return [
            'event' => $this->event->value,
            'booking_id' => $this->booking->id,
            'booking_code' => $this->booking->code,
            'modality' => $this->modalityValue(),
            'title' => $copy['title'],
            'detail' => $copy['detail'],
            'beneficiary_name' => $copy['beneficiaryName'],
            'is_for_relative' => $copy['isForRelative'],
            'appointment_date' => $this->booking->appointment_date?->toDateString(),
            'appointment_time' => $this->normalizedTime(),
            'doctor_name' => $this->doctorName(),
            'specialty_name' => $this->specialtyName(),
            'action_url' => $copy['actionUrl'],
            'icon' => $this->event->icon(),
            'tone' => $this->event->tone(),
            'meta' => $this->context,
        ];
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $copy = $this->buildCopy($notifiable);
        $name = $notifiable instanceof User ? trim($notifiable->name) : '';
        $greeting = $name !== '' ? "Hola, {$name}:" : 'Hola:';
        $appName = (string) config('app.name', 'MedicAraguaney');
        $dateTimeLabel = $this->formattedDateTime();
        $location = $this->locationLabel();

        $mail = (new MailMessage)
            ->subject("{$copy['mailSubject']} ({$this->booking->code}) · {$appName}")
            ->greeting($greeting)
            ->line($copy['mailIntro']);

        if ($copy['isForRelative'] && $copy['beneficiaryName'] !== null) {
            $mail->line("**Paciente:** {$copy['beneficiaryName']}");
        }

        $mail->line("**Especialidad:** {$this->specialtyName()}")
            ->line("**Profesional:** {$this->doctorName()}")
            ->line("**Fecha y hora:** {$dateTimeLabel}");

        if ($location !== null) {
            $mail->line("**Sede / Modalidad:** {$location}");
        }

        if ($this->event === AppointmentNotificationEvent::Cancelled) {
            $reason = trim((string) ($this->context['reason'] ?? $this->booking->cancellation_reason ?? ''));

            if ($reason !== '') {
                $mail->line("**Motivo:** {$reason}");
            }
        }

        if ($this->event === AppointmentNotificationEvent::Rescheduled) {
            $previousDate = $this->formatDateString((string) ($this->context['previous_date'] ?? ''));
            $previousTime = $this->formatTimeString((string) ($this->context['previous_time'] ?? ''));

            if ($previousDate !== null) {
                $previousLabel = $previousTime !== null ? "{$previousDate} · {$previousTime}" : $previousDate;
                $mail->line("**Fecha anterior:** {$previousLabel}");
            }
        }

        return $mail
            ->action('Ver mis citas', url($copy['actionUrl']))
            ->line('Gracias por confiar en '.$appName.'.');
    }

    /**
     * @return array<string, mixed>
     */
    public function toWebPush(object $notifiable): array
    {
        $copy = $this->buildCopy($notifiable);

        return [
            'title' => $copy['title'],
            'body' => $copy['detail'],
            'icon' => '/brand/medicaraguaney-logo-color.png',
            'badge' => '/apple-touch-icon.png',
            'tag' => "appointment-{$this->booking->id}-{$this->event->value}",
            'url' => $copy['actionUrl'],
            'data' => [
                'booking_id' => $this->booking->id,
                'event' => $this->event->value,
                'url' => $copy['actionUrl'],
            ],
        ];
    }

    public static function isWebPushConfigured(): bool
    {
        return trim((string) config('services.webpush.vapid_public_key', '')) !== ''
            && trim((string) config('services.webpush.vapid_private_key', '')) !== '';
    }

    /**
     * @return array{
     *     title: string,
     *     detail: string,
     *     mailSubject: string,
     *     mailIntro: string,
     *     actionUrl: string,
     *     beneficiaryName: string|null,
     *     isForRelative: bool
     * }
     */
    private function buildCopy(object $notifiable): array
    {
        $beneficiaryName = $this->booking->patient?->name !== null
            ? trim($this->booking->patient->name)
            : null;
        $isForRelative = $notifiable instanceof User
            && (int) $notifiable->id !== (int) $this->booking->patient_user_id
            && $beneficiaryName !== null
            && $beneficiaryName !== '';

        $specialty = $this->specialtyName();
        $doctor = $this->doctorName();
        $dateTime = $this->formattedDateTime();
        $queueSuffix = $this->booking->queue_number !== null ? " · Turno #{$this->booking->queue_number}" : '';
        $relativePrefix = $isForRelative ? "Para {$beneficiaryName}: " : '';

        $actionUrl = $this->event === AppointmentNotificationEvent::Completed
            ? '/patient-dashboard?view=completed'
            : '/patient-dashboard';

        return match ($this->event) {
            AppointmentNotificationEvent::Approved => [
                'title' => "Cita aprobada · {$specialty}",
                'detail' => "{$relativePrefix}{$doctor} · {$dateTime}{$queueSuffix}",
                'mailSubject' => 'Tu cita ha sido aprobada',
                'mailIntro' => ! empty($this->context['specialist_referral'])
                    ? 'Se registró una referencia médica con una cita confirmada para ti.'
                    : 'Tu solicitud de cita médica fue aprobada y confirmada.',
                'actionUrl' => $actionUrl,
                'beneficiaryName' => $beneficiaryName,
                'isForRelative' => $isForRelative,
            ],
            AppointmentNotificationEvent::Cancelled => [
                'title' => "Cita cancelada · {$specialty}",
                'detail' => $this->buildCancelledDetail($relativePrefix, $dateTime),
                'mailSubject' => 'Tu cita ha sido cancelada',
                'mailIntro' => 'Te informamos que la siguiente cita médica fue cancelada.',
                'actionUrl' => $actionUrl,
                'beneficiaryName' => $beneficiaryName,
                'isForRelative' => $isForRelative,
            ],
            AppointmentNotificationEvent::Rescheduled => [
                'title' => "Cita reprogramada · {$specialty}",
                'detail' => "{$relativePrefix}Nueva fecha: {$dateTime}{$queueSuffix}",
                'mailSubject' => 'Tu cita ha sido reprogramada',
                'mailIntro' => 'Tu cita médica fue reprogramada para una nueva fecha y turno.',
                'actionUrl' => $actionUrl,
                'beneficiaryName' => $beneficiaryName,
                'isForRelative' => $isForRelative,
            ],
            AppointmentNotificationEvent::Completed => [
                'title' => "Cita finalizada · {$specialty}",
                'detail' => "{$relativePrefix}Atendida con {$doctor}. Puedes revisar y calificar tu atención.",
                'mailSubject' => 'Tu consulta ha finalizado',
                'mailIntro' => 'Tu cita médica fue marcada como finalizada. Ya puedes consultarla en tu historial de consultas finalizadas.',
                'actionUrl' => $actionUrl,
                'beneficiaryName' => $beneficiaryName,
                'isForRelative' => $isForRelative,
            ],
            AppointmentNotificationEvent::Reminder48h => [
                'title' => 'Recordatorio: tu cita es en 48 horas',
                'detail' => "{$relativePrefix}{$specialty} con {$doctor} · {$dateTime}{$queueSuffix}",
                'mailSubject' => 'Recordatorio: tu cita es en 48 horas',
                'mailIntro' => 'Te recordamos que tienes una cita médica confirmada en aproximadamente 48 horas.',
                'actionUrl' => $actionUrl,
                'beneficiaryName' => $beneficiaryName,
                'isForRelative' => $isForRelative,
            ],
            AppointmentNotificationEvent::Reminder24h => [
                'title' => 'Recordatorio: tu cita es en 24 horas',
                'detail' => "{$relativePrefix}{$specialty} con {$doctor} · {$dateTime}{$queueSuffix}",
                'mailSubject' => 'Recordatorio: tu cita es en 24 horas',
                'mailIntro' => 'Te recordamos que tienes una cita médica confirmada dentro de las próximas 24 horas.',
                'actionUrl' => $actionUrl,
                'beneficiaryName' => $beneficiaryName,
                'isForRelative' => $isForRelative,
            ],
        };
    }

    private function buildCancelledDetail(string $relativePrefix, string $dateTime): string
    {
        $reason = trim((string) ($this->context['reason'] ?? $this->booking->cancellation_reason ?? ''));

        if ($reason !== '') {
            return "{$relativePrefix}{$dateTime} · Motivo: {$reason}";
        }

        return "{$relativePrefix}{$dateTime}";
    }

    private function specialtyName(): string
    {
        return trim((string) ($this->booking->specialty_name ?: $this->booking->specialty?->name ?: 'Consulta médica'));
    }

    private function doctorName(): string
    {
        return trim((string) ($this->booking->doctor_name ?: $this->booking->doctor?->user?->name ?: 'Especialista asignado'));
    }

    private function modalityValue(): string
    {
        if ($this->booking->appointment_modality instanceof AppointmentModality) {
            return $this->booking->appointment_modality->value;
        }

        return (string) ($this->booking->appointment_modality ?? AppointmentModality::InPerson->value);
    }

    private function locationLabel(): ?string
    {
        $modalityLabel = match ($this->modalityValue()) {
            AppointmentModality::Video->value => 'Videoconsulta',
            AppointmentModality::Laboratory->value => 'Laboratorio',
            default => 'Presencial',
        };

        $center = trim((string) ($this->booking->outpatient_center ?: $this->booking->ambulatory?->name ?: ''));

        if ($center !== '') {
            return "{$modalityLabel} · {$center}";
        }

        return $modalityLabel;
    }

    private function normalizedTime(): ?string
    {
        $raw = trim((string) ($this->booking->appointment_time ?? ''));

        if ($raw === '') {
            return null;
        }

        return substr($raw, 0, 5);
    }

    private function formattedDateTime(): string
    {
        $date = $this->booking->appointment_date?->format('d/m/Y') ?? 'Fecha por confirmar';
        $time = $this->formatTimeString($this->normalizedTime() ?? '');

        return $time !== null ? "{$date} · {$time}" : $date;
    }

    private function formatDateString(string $rawDate): ?string
    {
        $trimmed = trim($rawDate);

        if ($trimmed === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($trimmed)->format('d/m/Y');
        } catch (\Throwable) {
            return $trimmed;
        }
    }

    private function formatTimeString(string $rawTime): ?string
    {
        $trimmed = trim($rawTime);

        if ($trimmed === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($trimmed)->format('h:i A');
        } catch (\Throwable) {
            return substr($trimmed, 0, 5);
        }
    }
}
