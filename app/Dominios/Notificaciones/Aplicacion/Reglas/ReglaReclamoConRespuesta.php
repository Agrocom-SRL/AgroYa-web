<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoConRespuesta;
use InvalidArgumentException;

/** Una de las partes escribió en un reclamo: le toca a soporte (ADR 0110). */
final class ReglaReclamoConRespuesta implements ReglaNotificacion
{
    public function evento(): string
    {
        return ReclamoConRespuesta::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof ReclamoConRespuesta) {
            throw new InvalidArgumentException('ReglaReclamoConRespuesta solo atiende ReclamoConRespuesta.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::ReclamoConRespuesta,
            claveEvento: "reclamo_con_respuesta:{$evento->reclamoId}:{$evento->mensajeId}",
            parametros: ['reclamo' => $evento->reclamoId],
            recurso: RecursoNotificable::Reclamo,
            recursoId: $evento->reclamoId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
            actorUsuarioId: $evento->usuarioId,
        );
    }
}
