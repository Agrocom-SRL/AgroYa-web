<?php

namespace App\Dominios\Solicitudes\Dominio;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;

/**
 * Qué sigue de la verificación de identidad de un cliente (ADR 0046, punto 13). Los valores son los mismos que la app
 * ya conoce del proveedor (`siguiente_paso` de `GET /api/proveedores/mi`), sin los pasos del dron:
 * `listo`, `subir_documentos`, `en_revision`, `corregir`, `suspendido` y `baja`. Pura.
 */
enum SiguientePasoDeVerificacion: string
{
    /** Aprobado: nada pendiente. */
    case Listo = 'listo';

    /** Pendiente, y a la selfie o al documento les falta una foto que nadie ha subido (o que se rechazó). */
    case SubirDocumentos = 'subir_documentos';

    /** Pendiente con todo subido: espera la revisión de un administrador. */
    case EnRevision = 'en_revision';

    /** Rechazado: corrige lo observado y sube la foto de nuevo; al completarla vuelve a revisión. */
    case Corregir = 'corregir';

    case Suspendido = 'suspendido';

    case Baja = 'baja';

    /**
     * @param  list<string>  $sinSubir  Tipos obligatorios sin foto aprobada ni en revisión.
     */
    public static function de(EstadoAprobacion $estado, array $sinSubir): self
    {
        return match ($estado) {
            EstadoAprobacion::Aprobado => self::Listo,
            EstadoAprobacion::Pendiente => $sinSubir === [] ? self::EnRevision : self::SubirDocumentos,
            EstadoAprobacion::Rechazado => self::Corregir,
            EstadoAprobacion::Suspendido => self::Suspendido,
            EstadoAprobacion::Baja => self::Baja,
        };
    }
}
