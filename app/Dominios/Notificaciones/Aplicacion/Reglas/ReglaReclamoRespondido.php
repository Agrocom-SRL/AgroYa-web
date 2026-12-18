<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Reclamos\Contratos\Eventos\ReclamoRespondido;
use InvalidArgumentException;

/**
 * Un mensaje de soporte en un reclamo le importa a las partes a las que va: llega a su campana y por push. La clave lleva el
 * mensaje: cada respuesta es otro aviso.
 * Lleva a la solicitud: la app abre el reclamo desde el trabajo; el id del reclamo va en `datos.reclamo_id`.
 */
final class ReglaReclamoRespondido implements ReglaNotificacion
{
    public function evento(): string
    {
        return ReclamoRespondido::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof ReclamoRespondido) {
            throw new InvalidArgumentException('ReglaReclamoRespondido solo atiende ReclamoRespondido.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::ReclamoRespondido,
            claveEvento: "reclamo_respondido:{$evento->reclamoId}:{$evento->mensajeId}",
            parametros: ['solicitud' => $evento->solicitudId, 'reclamo' => $evento->reclamoId, 'dato_reclamo_id' => $evento->reclamoId],
            recurso: RecursoNotificable::Solicitud,
            recursoId: $evento->solicitudId,
            destinatarios: array_map(static fn (int $usuarioId): Destinatario => Destinatario::usuario($usuarioId), $evento->usuariosDestinatarios),
        );
    }
}
