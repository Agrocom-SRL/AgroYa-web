<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Compartido\Contratos\Eventos\SolicitudDeCambioDeDatosResuelta;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use InvalidArgumentException;

/**
 * Un administrador resolvió la solicitud de cambio de datos personales de una cuenta (ADR 0088): solo le importa a esa
 * cuenta. Aprobada o rechazada (con el motivo, que se lee en la bandeja; el push lleva un texto genérico). Una solicitud
 * se resuelve una sola vez, así que su id hace la clave idempotente.
 */
final class ReglaCambioDeDatosResuelto implements ReglaNotificacion
{
    public function evento(): string
    {
        return SolicitudDeCambioDeDatosResuelta::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof SolicitudDeCambioDeDatosResuelta) {
            throw new InvalidArgumentException('ReglaCambioDeDatosResuelto solo atiende SolicitudDeCambioDeDatosResuelta.');
        }

        $tipo = $evento->aprobada ? TipoNotificacion::CambioDeDatosAprobado : TipoNotificacion::CambioDeDatosRechazado;

        return new NotificacionArmada(
            tipo: $tipo,
            claveEvento: "{$tipo->value}:{$evento->solicitudId}",
            parametros: $evento->aprobada ? [] : ['motivo' => (string) $evento->motivoRechazo],
            recurso: RecursoNotificable::SolicitudCambioDatos,
            recursoId: $evento->solicitudId,
            destinatarios: [Destinatario::usuario($evento->usuarioId)],
        );
    }
}
