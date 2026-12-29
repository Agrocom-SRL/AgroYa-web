<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\RolDestinatario;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Seguridad\Contratos\LecturaCuentas;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentosDeSujetoActualizados;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Una cuenta subió su selfie o su documento (ADR 0110): en la campana un aviso por tramo de cinco minutos; el correo cuenta
 * cada archivo y los agrupa en uno solo.
 */
final class ReglaDocumentosPorRevisar implements ReglaNotificacion
{
    public function __construct(private readonly LecturaCuentas $cuentas) {}

    public function evento(): string
    {
        return DocumentosDeSujetoActualizados::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof DocumentosDeSujetoActualizados) {
            throw new InvalidArgumentException('ReglaDocumentosPorRevisar solo atiende DocumentosDeSujetoActualizados.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::DocumentosPorRevisar,
            claveEvento: "documentos_por_revisar:{$evento->sujetoTipo}-{$evento->sujetoId}:".intdiv(now()->getTimestamp(), 300),
            parametros: ['nombre' => $this->cuentas->porIds([$evento->actorUsuarioId])[$evento->actorUsuarioId]->nombre ?? ''],
            recurso: RecursoNotificable::from($evento->sujetoTipo),
            recursoId: $evento->sujetoId,
            destinatarios: [Destinatario::rol(RolDestinatario::Administrador)],
            actorUsuarioId: $evento->actorUsuarioId,
            claveDeCorreo: 'documento:'.Str::uuid(),
        );
    }
}
