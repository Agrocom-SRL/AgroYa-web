<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Soporte\Contratos\Eventos\TicketCreado;
use InvalidArgumentException;

/**
 * Un ticket nuevo le importa a soporte (ADR 0057): llega a los administradores del panel. La clave es el ticket: se avisa una vez.
 */
final class ReglaTicketCreado implements ReglaNotificacion
{
    public function evento(): string
    {
        return TicketCreado::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof TicketCreado) {
            throw new InvalidArgumentException('ReglaTicketCreado solo atiende TicketCreado.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::TicketCreado,
            claveEvento: NotificacionArmada::claveDe(TipoNotificacion::TicketCreado, $evento->ticketId),
            parametros: [
                'categoria' => mb_strtolower(Texto::de('soporte.categoria.'.$evento->categoria)),
                'app' => mb_strtolower(Texto::de('soporte.panel.app_'.$evento->app)),
            ],
            recurso: RecursoNotificable::Ticket,
            recursoId: $evento->ticketId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
        );
    }
}
