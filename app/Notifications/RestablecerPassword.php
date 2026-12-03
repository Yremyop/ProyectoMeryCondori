<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Correo con el enlace para restablecer la contraseña del Administrador. */
class RestablecerPassword extends Notification
{
    public function __construct(public string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutos = config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('Restablecer contraseña · Bordados T&O')
            ->greeting('Hola, ' . $notifiable->nombre)
            ->line('Recibimos una solicitud para restablecer la contraseña del usuario "' . $notifiable->usuario . '" en el sistema de ventas de Bordados T&O.')
            ->action('Crear nueva contraseña', route('password.reset', ['token' => $this->token, 'usuario' => $notifiable->usuario]))
            ->line("El enlace vence en $minutos minutos y solo puede usarse una vez.")
            ->line('Si no lo pediste, ignora este correo: tu contraseña no cambiará.')
            ->salutation('Bordados T&O');
    }
}
