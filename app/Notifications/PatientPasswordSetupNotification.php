<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PatientPasswordSetupNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $email,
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

        $resetUrl = route('password.reset', [
            'token' => $this->token,
            'email' => $this->email,
        ]);

        $brokerName = (string) config('auth.defaults.passwords', 'users');
        $expireMinutes = (int) config("auth.passwords.{$brokerName}.expire", 60);

        return (new MailMessage)
            ->subject('Activa tu cuenta y establece tu contraseña')
            ->greeting($greeting)
            ->line('El personal asistencial de '.config('app.name').' ha registrado tu ficha de paciente.')
            ->line('Para proteger tu información médica, hemos generado tu cuenta con una contraseña temporal interna. Haz clic en el siguiente botón para crear tu propia contraseña de acceso:')
            ->action('Establecer mi contraseña', $resetUrl)
            ->line("Este enlace expirará en {$expireMinutes} minutos y solo puede utilizarse una vez.")
            ->line('Si el enlace expira, podrás solicitar uno nuevo desde la pantalla de inicio de sesión en la opción "¿Olvidaste tu contraseña?".')
            ->line('Si no reconoces este registro, por favor comunícate con nuestro equipo de atención al paciente.');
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
