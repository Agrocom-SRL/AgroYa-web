<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Soporte\Contratos\Eventos\TicketReabierto;
use InvalidArgumentException;

/** La persona reabrió su ticket: le toca a soporte (ADR 0110). La clave lleva la reapertura: cada una es otro aviso. */
final class ReglaTicketReabierto implements ReglaNotificacion
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

    public function evento(): string
    {
        return TicketReabierto::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof TicketReabierto) {
            throw new InvalidArgumentException('ReglaTicketReabierto solo atiende TicketReabierto.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::TicketReabierto,
            claveEvento: "ticket_reabierto:{$evento->ticketId}:{$evento->reaperturaId}",
            parametros: ['nombre' => $this->cuentas->porIds([$evento->usuarioId])[$evento->usuarioId]->nombre ?? ''],
            recurso: RecursoNotificable::Ticket,
            recursoId: $evento->ticketId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
            actorUsuarioId: $evento->usuarioId,
        );
    }
}
