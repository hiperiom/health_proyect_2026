<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetCodeNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $code,
        public readonly int $expiresInMinutes = 15,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $name = trim((string) ($notifiable->name ?? ''));
        $greeting = $name !== '' ? "Hola, {$name}:" : 'Hola:';

        return (new MailMessage)
            ->subject('Código de verificación para restablecer tu contraseña')
            ->greeting($greeting)
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta en '.config('app.name').'.')
            ->line('Copia y pega el siguiente código de verificación de 6 dígitos en la pantalla donde solicitaste la recuperación:')
            ->line('**'.$this->code.'**')
            ->line("Este código expirará en {$this->expiresInMinutes} minutos y solo puede utilizarse una vez.")
            ->line('Si no solicitaste este cambio, puedes ignorar este correo de forma segura; tu contraseña actual no será modificada.');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [];
    }
}
