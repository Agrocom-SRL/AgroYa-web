<?php

namespace App\Dominios\Notificaciones\Aplicacion\Reglas;

use App\Dominios\Compartido\Infraestructura\Idioma\Texto;
use App\Dominios\Notificaciones\Dominio\Destinatario;
use App\Dominios\Notificaciones\Dominio\NotificacionArmada;
use App\Dominios\Notificaciones\Dominio\RecursoNotificable;
use App\Dominios\Notificaciones\Dominio\ReglaNotificacion;
use App\Dominios\Notificaciones\Dominio\TipoNotificacion;
use App\Dominios\Verificacion\Contratos\Eventos\DocumentoRechazado;
use InvalidArgumentException;

/**
 * Un administrador rechazó la selfie o el documento de identidad de un cliente (ADR 0046, punto 13): se le avisa a su cuenta
 * con el motivo, para que suba la foto de nuevo. La clave lleva el id del documento: cada rechazo es un aviso.
 */
final class ReglaDocumentoRechazado implements ReglaNotificacion
{
    public function evento(): string
    {
        return DocumentoRechazado::class;
    }

    public function armar(object $evento): NotificacionArmada
    {
        if (! $evento instanceof DocumentoRechazado) {
            throw new InvalidArgumentException('ReglaDocumentoRechazado solo atiende DocumentoRechazado.');
        }

        return new NotificacionArmada(
            tipo: TipoNotificacion::VerificacionRechazada,
            claveEvento: "verificacion_rechazada:{$evento->documentoId}",
            parametros: [
                'documento' => mb_strtolower(Texto::de('proveedores.documentos.tipo.'.$evento->tipoDocumento)),
                'motivo' => $evento->motivo,
            ],
            recurso: RecursoNotificable::Documento,
            recursoId: $evento->documentoId,
            destinatarios: array_map(static fn (int $usuarioId): Destinatario => Destinatario::usuario($usuarioId), $evento->usuariosDestinatarios),
        );
    }
}
