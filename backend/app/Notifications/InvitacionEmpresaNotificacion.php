<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitacionEmpresaNotificacion extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $url,
        private readonly string $nombreEmpresa,
        private readonly string $nombreRol,
        private readonly int $diasVigencia,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Invitación a CAMDIX ERP')
            ->greeting('Te invitaron a CAMDIX ERP')
            ->line('La empresa '.$this->nombreEmpresa.' te invitó a incorporarte con el rol '.$this->nombreRol.'.')
            ->action('Revisar invitación', $this->url)
            ->line('El enlace vence en '.$this->diasVigencia.' días y solo puede utilizarse una vez.')
            ->line('Si no esperabas esta invitación, puedes ignorar este correo.');
    }
}
