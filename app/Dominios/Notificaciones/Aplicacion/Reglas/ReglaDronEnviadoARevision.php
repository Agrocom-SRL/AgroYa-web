<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Flota\Contratos\Eventos\DronEnviadoARevision;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Datos o fotos de un dron por revisar: en la campana un aviso por tramo de cinco minutos; el correo los cuenta uno por uno (ADR 0110). */
final class ReglaDronEnviadoARevision implements ReglaNotificacion
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

    public function evento(): string
    {
        return DronEnviadoARevision::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof DronEnviadoARevision) {
            throw new InvalidArgumentException('ReglaDronEnviadoARevision solo atiende DronEnviadoARevision.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::DronPorRevisar,
            claveEvento: 'dron_por_revisar:'.$evento->dronId.':'.intdiv(now()->getTimestamp(), 300),
            parametros: ['nombre' => $this->cuentas->porIds([$evento->actorUsuarioId])[$evento->actorUsuarioId]->nombre ?? ''],
            recurso: RecursoNotificable::Dron,
            recursoId: $evento->dronId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
            actorUsuarioId: $evento->actorUsuarioId,
            claveDeCorreo: 'dron:'.Str::uuid(),
        );
    }
}
