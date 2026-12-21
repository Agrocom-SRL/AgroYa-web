<?php

namespace App\Dominios\Compartido\Dominio;

/**
 * Qué sigue de la verificación de identidad de una cuenta (ADR 0046, punto 13; ADR 0100, punto 9): los mismos
 * valores para cliente, proveedor y operador, sin los pasos del dron (`registrar_dron`, `subir_fotos_dron`, que
 * `GET /api/proveedores/mi` agrega por su cuenta): `listo`, `subir_documentos`, `en_revision`, `corregir`,
 * `suspendido` y `baja`. Pura. Vive en `Compartido` porque la usan `Solicitudes` (para su cliente) y `Verificacion`
 * (de forma genérica, para cualquier sujeto) sin importarse entre sí (ADR 0003, regla 2); antes de la F-C del ADR
 * 0100 vivía en `Solicitudes\Dominio`, cuando solo el cliente la necesitaba.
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
     * Valor terminal de la respuesta de subir una foto (ADR 0066): la persona ya subió todo lo que le tocaba y la app sigue al inicio sin esperar
     * la revisión, porque entrar no exige documentos aprobados. Solo lo devuelven `PUT /api/verificacion/selfie` y `/documento`; `GET /api/verificacion`
     * sigue diciendo `en_revision` o `listo`.
     */
    case Inicio = 'inicio';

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

    /**
     * El paso que responde una subida: igual que {@see self::de()} salvo que, con la cuenta pendiente o aprobada y nada más por subir, es el
     * terminal `inicio`.
     *
     * @param  list<string>  $sinSubir
     */
    public static function trasSubir(EstadoAprobacion $estado, array $sinSubir): self
    {
        if ($sinSubir === [] && ($estado === EstadoAprobacion::Pendiente || $estado === EstadoAprobacion::Aprobado)) {
            return self::Inicio;
        }

        return self::de($estado, $sinSubir);
    }
}
