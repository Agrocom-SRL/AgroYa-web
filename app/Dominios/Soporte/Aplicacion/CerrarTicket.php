<?php

namespace App\Dominios\Soporte\Aplicacion;

use App\Dominios\Soporte\Aplicacion\MaquinaEstados\MaquinaEstadosTicket;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Dominio\Excepciones\TicketInvalido;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;

/**
 * Cierra un ticket: la persona cuando su caso quedó resuelto, o soporte. Cerrar dos veces devuelve el mismo
 * ticket. Un ticket cerrado se puede reabrir ({@see ReabrirTicket}).
 */
final class CerrarTicket
{
    public function __construct(
        private readonly MaquinaEstadosTicket $estados,
        private readonly ParticipanteDeTicket $participantes,
    ) {}

    /** @throws TicketInvalido */
    public function comoPersona(int $usuarioId, int $ticketId): Ticket
    {
        $parte = $this->participantes->parteDe($usuarioId);
        $ticket = $this->participantes->ticket($usuarioId, $ticketId);

        return $this->cerrar($ticket, $usuarioId, $parte->value);
    }

    /** @throws TicketInvalido */
    public function comoSoporte(int $actorUsuarioId, int $ticketId): Ticket
    {
        $ticket = Ticket::query()->find($ticketId) ?? throw TicketInvalido::ticketAjeno();

        return $this->cerrar($ticket, $actorUsuarioId, 'soporte');
    }

    private function cerrar(Ticket $ticket, int $actorUsuarioId, string $rol): Ticket
    {
        if ($ticket->estado === EstadoTicket::Cerrado) {
            return $ticket;
        }

        return $this->estados->transicionar($ticket, EstadoTicket::Cerrado, $actorUsuarioId, $rol, null, [
            'cerrado_en' => now(),
            'cerrado_por_rol' => $rol,
            'ultima_actividad_en' => now(),
        ]);
    }
}
