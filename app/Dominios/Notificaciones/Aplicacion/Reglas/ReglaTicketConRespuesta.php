<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Soporte\Contratos\Eventos\TicketConRespuesta;
use InvalidArgumentException;

/**
 * Que la persona conteste en su ticket le importa a soporte (ADR 0057): llega a los administradores del panel. La clave lleva el mensaje: cada respuesta es otro aviso.
 */
final class ReglaTicketConRespuesta implements ReglaNotificacion
{
    public function evento(): string
    {
        return TicketConRespuesta::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof TicketConRespuesta) {
            throw new InvalidArgumentException('ReglaTicketConRespuesta solo atiende TicketConRespuesta.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::TicketConRespuesta,
            claveEvento: "ticket_con_respuesta:{$evento->ticketId}:{$evento->mensajeId}",
            parametros: ['ticket' => $evento->ticketId],
            recurso: RecursoNotificable::Ticket,
            recursoId: $evento->ticketId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
        );
    }
}
