<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatAbierto;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use InvalidArgumentException;

/** Un reporte del chat espera moderación (ADR 0110). */
final class ReglaReporteDelChatAbierto implements ReglaNotificacion
{
    public function evento(): string
    {
        return ReporteDelChatAbierto::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof ReporteDelChatAbierto) {
            throw new InvalidArgumentException('ReglaReporteDelChatAbierto solo atiende ReporteDelChatAbierto.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::ReporteDelChatAbierto,
            claveEvento: NotificacionArmada::claveDe(TipoNotificacion::ReporteDelChatAbierto, $evento->reporteId),
            parametros: ['solicitud' => $evento->solicitudId],
            recurso: RecursoNotificable::Solicitud,
            recursoId: $evento->solicitudId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
            actorUsuarioId: $evento->usuarioId,
        );
    }
}
