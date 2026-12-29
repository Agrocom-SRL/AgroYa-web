<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Solicitudes\Contratos\Eventos\ClienteRegistrado;
use InvalidArgumentException;

/** Un cliente nuevo espera revisión (ADR 0110). */
final class ReglaClienteRegistrado implements ReglaNotificacion
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

    public function evento(): string
    {
        return ClienteRegistrado::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof ClienteRegistrado) {
            throw new InvalidArgumentException('ReglaClienteRegistrado solo atiende ClienteRegistrado.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::ClienteRegistrado,
            claveEvento: NotificacionArmada::claveDe(TipoNotificacion::ClienteRegistrado, $evento->clienteId),
            parametros: ['nombre' => $this->cuentas->porIds([$evento->usuarioId])[$evento->usuarioId]->nombre ?? ''],
            recurso: RecursoNotificable::Cliente,
            recursoId: $evento->clienteId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
            actorUsuarioId: $evento->usuarioId,
        );
    }
}
