<?php

namespace App\Dominios\Soporte\Infraestructura\Notificaciones;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** La respuesta de la oficina a un ticket sin cuenta que dejó correo (ADR 0112). En cola. */
final class RespuestaDeTicketWeb extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $ticketId,
        public readonly string $nombre,
        public readonly string $texto,
    ) {}

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        // `MailMessage` interpreta Markdown: el nombre y el texto van en una vista propia, escapados.
        return (new MailMessage)
            ->subject(__('soporte.web.correo.asunto', ['id' => $this->ticketId], 'es'))
            ->view(
                ['html' => 'soporte::correos.respuesta', 'text' => 'soporte::correos.respuesta-texto'],
                ['ticketId' => $this->ticketId, 'nombre' => $this->nombre, 'texto' => $this->texto],
            );
    }
}
