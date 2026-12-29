<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\Eventos\EliminacionDeCuentaFallida;
use InvalidArgumentException;

/** Aviso de operación: una eliminación de cuenta vencida falló. Uno por solicitud, aunque se reintente a diario. */
final class ReglaEliminacionDeCuentaFallida implements ReglaNotificacion
{
    public function evento(): string
    {
        return EliminacionDeCuentaFallida::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof EliminacionDeCuentaFallida) {
            throw new InvalidArgumentException('ReglaEliminacionDeCuentaFallida solo atiende EliminacionDeCuentaFallida.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::EliminacionFallida,
            claveEvento: NotificacionArmada::claveDe(TipoNotificacion::EliminacionFallida, $evento->eliminacionId),
            parametros: ['numero' => $evento->eliminacionId],
            // No hay pantalla de eliminaciones: como el trabajo, el aviso abre la primera pantalla visible.
            recurso: RecursoNotificable::Trabajo,
            recursoId: $evento->eliminacionId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
        );
    }
}
