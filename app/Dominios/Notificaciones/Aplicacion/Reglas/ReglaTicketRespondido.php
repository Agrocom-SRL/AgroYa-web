<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Soporte\Contratos\Eventos\TicketRespondido;
use InvalidArgumentException;

/**
 * Una respuesta de soporte le importa a quien escribió el ticket: llega a su campana en la app (ADR 0057). La clave lleva el mensaje: cada respuesta es otro aviso.
 */
final class ReglaTicketRespondido implements ReglaNotificacion
{
    public function evento(): string
    {
        return TicketRespondido::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof TicketRespondido) {
            throw new InvalidArgumentException('ReglaTicketRespondido solo atiende TicketRespondido.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::TicketRespondido,
            claveEvento: "ticket_respondido:{$evento->ticketId}:{$evento->mensajeId}",
            parametros: ['ticket' => $evento->ticketId],
            recurso: RecursoNotificable::Ticket,
            recursoId: $evento->ticketId,
            destinatarios: [Destinatario::usuario($evento->usuarioId)],
        );
    }
}
