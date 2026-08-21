<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

// Reemplaza la notificación de reset de Laravel, que arma un link a una vista
// Blade — este backend es API-only, el link tiene que apuntar al SPA.
class ResetPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(public string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = config('app.frontend_url').'/restablecer-password?token='.$this->token.'&email='.urlencode($notifiable->getEmailForPasswordReset());

        return (new MailMessage)
            ->subject('Recuperá tu contraseña — Gestión de Taller')
            ->greeting('Hola'.($notifiable->name ? ', '.$notifiable->name : '').'.')
            ->line('Recibimos un pedido para restablecer la contraseña de tu cuenta.')
            ->action('Elegir nueva contraseña', $url)
            ->line('Si vos no pediste esto, podés ignorar este mail — tu contraseña actual sigue funcionando.')
            ->line('Este link vence en 60 minutos.');
    }
}
