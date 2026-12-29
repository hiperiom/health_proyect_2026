<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountPasswordSetupNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $email,
        public readonly string $context = 'account_created',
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
        $appName = (string) config('app.name');

        if ($this->context === 'password_reset') {
            return (new MailMessage)
                ->subject('Restablece la contraseña de tu cuenta')
                ->greeting($greeting)
                ->line("Un administrador ha solicitado restablecer la contraseña de tu cuenta en {$appName}.")
                ->line('Por seguridad, no enviamos contraseñas en texto plano. Haz clic en el siguiente botón para definir una nueva contraseña:')
                ->action('Restablecer contraseña', $resetUrl)
                ->line("Este enlace expirará en {$expireMinutes} minutos y solo puede utilizarse una vez.")
                ->line('Si no solicitaste este cambio, puedes ignorar este mensaje y tu cuenta permanecerá protegida.');
        }

        return (new MailMessage)
            ->subject('Activa tu cuenta y establece tu contraseña')
            ->greeting($greeting)
            ->line("Se ha creado tu cuenta en {$appName}.")
            ->line('Para proteger tu información, tu cuenta se generó con una credencial interna aleatoria. Haz clic en el siguiente botón para crear tu propia contraseña de acceso y verificar tu correo electrónico:')
            ->action('Establecer contraseña', $resetUrl)
            ->line("Este enlace expirará en {$expireMinutes} minutos y solo puede utilizarse una vez.")
            ->line('Si el enlace expira, podrás solicitar uno nuevo desde la pantalla de inicio de sesión en la opción "¿Olvidaste tu contraseña?".')
            ->line('Si no reconoces este registro, por favor comunícate con nuestro equipo de soporte.');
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
