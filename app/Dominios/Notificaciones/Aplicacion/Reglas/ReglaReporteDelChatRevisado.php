<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Negociacion\Contratos\Eventos\ReporteDelChatRevisado;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use InvalidArgumentException;

/**
 * Un reporte del chat revisado le importa a quien lo hizo: un agradecimiento en su campana y por push, sin la resolución ni
 * la sanción a la otra parte. Lleva a la solicitud del chat. La clave es el reporte: se resuelve una sola vez.
 */
final class ReglaReporteDelChatRevisado implements ReglaNotificacion
{
    public function evento(): string
    {
        return ReporteDelChatRevisado::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof ReporteDelChatRevisado) {
            throw new InvalidArgumentException('ReglaReporteDelChatRevisado solo atiende ReporteDelChatRevisado.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::ReporteRevisado,
            claveEvento: NotificacionArmada::claveDe(TipoNotificacion::ReporteRevisado, $evento->reporteId),
            parametros: ['solicitud' => $evento->solicitudId, 'reporte' => $evento->reporteId],
            recurso: RecursoNotificable::Solicitud,
            recursoId: $evento->solicitudId,
            destinatarios: [Destinatario::usuario($evento->reportanteUsuarioId)],
        );
    }
}
