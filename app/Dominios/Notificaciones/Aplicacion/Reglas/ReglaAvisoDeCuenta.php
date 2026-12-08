<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Compartido\Contratos\Eventos\AvisoDeCuenta;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use InvalidArgumentException;

/**
 * Los avisos de la rescisión escalonada, la reprogramación, «Trabajo iniciado» y las restricciones (ADR 0057). El evento ya
 * trae el tipo, la clave idempotente y las cuentas; si `paraAdministradores`, el aviso también va al rol administrador.
 */
final class ReglaAvisoDeCuenta implements ReglaNotificacion
{
    public function evento(): string
    {
        return AvisoDeCuenta::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof AvisoDeCuenta) {
            throw new InvalidArgumentException('ReglaAvisoDeCuenta solo atiende AvisoDeCuenta.');
        }

        $destinatarios = array_map(static fn (int $usuarioId): Destinatario => Destinatario::usuario($usuarioId), array_values(array_unique($evento->usuarios)));

        if ($evento->paraAdministradores) {
            $destinatarios[] = Destinatario::rol(RolDestinatario::Administrador);
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::from($evento->tipo),
            claveEvento: $evento->claveEvento,
            parametros: $evento->parametros,
            recurso: RecursoNotificable::Solicitud,
            recursoId: $evento->solicitudId,
            destinatarios: $destinatarios,
        );
    }
}
