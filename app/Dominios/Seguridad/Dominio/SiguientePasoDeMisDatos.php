<?php

namespace App\Dominios\Seguridad\Dominio;

use App\Dominios\Compartido\Dominio\EstadoAprobacion;

/**
 * Qué sigue del tramo de identidad visto desde «Mis datos» (`GET/PATCH /api/cuenta/mis-datos`): los mismos
 * códigos y la misma regla que ya usa la identidad del cliente y del proveedor (`siguiente_paso` de
 * `GET /api/verificacion` y `GET /api/proveedores/mi`, ADR 0046 punto 26 y ADR 0100), para que la app lea el
 * mismo vocabulario sin importar la pantalla. Es una copia propia de Seguridad —no importa el `Dominio` de
 * Solicitudes ni de Proveedores (ADR 0003, regla 2)— y, a diferencia de `GET /api/proveedores/mi`, no conoce los
 * pasos del registro del dron (`registrar_dron`, `subir_fotos_dron`): «mis datos» ve solo el tramo de
 * identidad, igual para cliente, proveedor independiente y operador. Pura.
 *
 * DUPLICADO TEMPORAL A CONSOLIDAR: hoy la regla canónica vive como `SiguientePasoDeVerificacion` en
 * `App\Dominios\Solicitudes\Dominio` (de donde Seguridad no puede importarla). La rama
 * `feature/verificacion-rutas-unicas` la está moviendo a `App\Dominios\Compartido\Dominio`, que sí es alcanzable
 * desde cualquier módulo (ADR 0003: Compartido queda fuera de las reglas de frontera). Cuando ese movimiento se
 * fusione, este enum se retira y {@see \App\Dominios\Seguridad\Aplicacion\ConsultarMisDatos} pasa a usar
 * directamente la versión de `Compartido` — sin tocar los códigos ni el contrato de la API, que ya son los mismos.
 */
enum SiguientePasoDeMisDatos: string
{
    /** Aprobada: nada pendiente de identidad. */
    case Listo = 'listo';

    /** Pendiente, y a la selfie o a algún documento le falta una foto que nadie subió (o que se rechazó). */
    case SubirDocumentos = 'subir_documentos';

    /** Pendiente con todo subido: espera la revisión de un administrador. */
    case EnRevision = 'en_revision';

    /** Rechazada: corrige lo observado y sube la foto de nuevo. */
    case Corregir = 'corregir';

    case Suspendido = 'suspendido';

    case Baja = 'baja';

    /** @param  list<string>  $documentosPorSubir Tipos obligatorios sin foto aprobada ni en revisión. */
    public static function de(EstadoAprobacion $estado, array $documentosPorSubir): self
    {
        return match ($estado) {
            EstadoAprobacion::Aprobado => self::Listo,
            EstadoAprobacion::Pendiente => $documentosPorSubir === [] ? self::EnRevision : self::SubirDocumentos,
            EstadoAprobacion::Rechazado => self::Corregir,
            EstadoAprobacion::Suspendido => self::Suspendido,
            EstadoAprobacion::Baja => self::Baja,
        };
    }
}
