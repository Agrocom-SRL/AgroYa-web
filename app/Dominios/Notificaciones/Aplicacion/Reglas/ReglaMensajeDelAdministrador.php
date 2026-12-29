<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Compartido\Contratos\Eventos\MensajeDelAdministradorEnviado;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use InvalidArgumentException;

final class ReglaMensajeDelAdministrador implements ReglaNotificacion
{
    public function evento(): string
    {
        return MensajeDelAdministradorEnviado::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof MensajeDelAdministradorEnviado) {
            throw new InvalidArgumentException('ReglaMensajeDelAdministrador solo atiende MensajeDelAdministradorEnviado.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::MensajeDelAdministrador,
            claveEvento: TipoNotificacion::MensajeDelAdministrador->value.":{$evento->accionId}",
            parametros: ['texto' => $evento->texto],
            // Un recurso que las apps publicadas ya conocen: tocarlo lleva a la cuenta.
            recurso: RecursoNotificable::from($evento->sujetoTipo),
            recursoId: $evento->sujetoId,
            destinatarios: [Destinatario::usuario($evento->usuarioId)],
        );
    }
}
