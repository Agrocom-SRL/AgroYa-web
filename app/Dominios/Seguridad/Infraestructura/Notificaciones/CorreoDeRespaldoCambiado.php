<?php

namespace App\Dominios\Seguridad\Infraestructura\Notificaciones;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al correo de respaldo ANTERIOR cuando la cuenta lo cambia desde la app: si no fue la persona, tiene a quién avisar. */
final class CorreoDeRespaldoCambiado extends Notification
{
    public function __construct(private readonly string $nombre) {}

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('seguridad.mis_datos.correo_cambiado_asunto'))
            ->greeting(__('seguridad.mis_datos.correo_cambiado_saludo', ['nombre' => $this->nombre]))
            ->line(__('seguridad.mis_datos.correo_cambiado_linea'))
            ->line(__('seguridad.mis_datos.correo_cambiado_alerta'))
            ->salutation(__('seguridad.codigos.correo_despedida'));
    }
}
