<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Soporte\Aplicacion\MaquinaEstados\MaquinaEstadosTicket;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;

/**
 * Soporte toma un ticket abierto: pasa a `en_atencion` con quien lo atiende. Idempotente: tomar un
 * ticket que ya se atiende no hace nada.
 */
final class TomarTicket
{
    public function __construct(private readonly MaquinaEstadosTicket $estados) {}

    /** @throws TicketInvalido */
    public function ejecutar(int $actorUsuarioId, int $ticketId): Ticket
    {
        $ticket = Ticket::query()->find($ticketId) ?? throw TicketInvalido::ticketAjeno();

        if ($ticket->estado === EstadoTicket::EnAtencion) {
            return $ticket;
        }

        return $this->estados->transicionar($ticket, EstadoTicket::EnAtencion, $actorUsuarioId, 'soporte', null, [
            'atendido_por' => $actorUsuarioId,
            'ultima_actividad_en' => now(),
        ]);
    }
}
