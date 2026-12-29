<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\Eventos\CambioDeDatosSolicitado;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use InvalidArgumentException;

/** Una cuenta pidió cambiar sus datos (ADR 0110). */
final class ReglaCambioDeDatosSolicitado implements ReglaNotificacion
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

    public function evento(): string
    {
        return CambioDeDatosSolicitado::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof CambioDeDatosSolicitado) {
            throw new InvalidArgumentException('ReglaCambioDeDatosSolicitado solo atiende CambioDeDatosSolicitado.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::CambioDeDatosSolicitado,
            claveEvento: NotificacionArmada::claveDe(TipoNotificacion::CambioDeDatosSolicitado, $evento->solicitudId),
            parametros: ['nombre' => $this->cuentas->porIds([$evento->usuarioId])[$evento->usuarioId]->nombre ?? ''],
            recurso: RecursoNotificable::SolicitudCambioDatos,
            recursoId: $evento->solicitudId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
            actorUsuarioId: $evento->usuarioId,
        );
    }
}
