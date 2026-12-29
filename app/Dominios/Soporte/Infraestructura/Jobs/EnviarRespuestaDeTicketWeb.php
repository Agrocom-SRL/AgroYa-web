<?php

namespace App\Dominios\Soporte\Infraestructura\Jobs;

use App\Dominios\Soporte\Infraestructura\Eloquent\MensajeDeTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;
use App\Dominios\Soporte\Infraestructura\Notificaciones\RespuestaDeTicketWeb;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Throwable;

/**
 * Envía por correo la respuesta a un ticket sin cuenta (ADR 0112). El trabajo en cola guarda solo ids: el nombre, el
 * correo y el texto se leen al enviar, así no quedan en la cola ni en los trabajos fallidos.
 */
final class EnviarRespuestaDeTicketWeb implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly int $ticketId,
        public readonly int $mensajeId,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        $ticket = Ticket::query()->find($this->ticketId);
        $mensaje = MensajeDeTicket::query()->find($this->mensajeId);

        if ($ticket === null || $mensaje === null || $ticket->contacto_correo === null) {
            return;
        }

        try {
            Notification::route('mail', $ticket->contacto_correo)
                ->notifyNow(new RespuestaDeTicketWeb($ticket->id, (string) $ticket->contacto_nombre, $mensaje->texto));
        } catch (Throwable $excepcion) {
            // El error del servidor de correo trae la dirección: se relanza solo su código, sin `previous`, para que no
            // quede en los trabajos fallidos ni en el log.
            throw new RuntimeException("No se pudo enviar la respuesta del ticket {$this->ticketId} (código {$excepcion->getCode()}).", (int) $excepcion->getCode());
        }
    }
}
