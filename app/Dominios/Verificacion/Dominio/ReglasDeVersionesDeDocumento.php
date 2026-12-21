<?php

namespace App\Dominios\Verificacion\Dominio;

/**
 * Reglas puras de las versiones de un documento (ADR 0073). Sin Eloquent ni base: reciben hechos y devuelven decisiones.
 *
 * - Subir: si el requisito ya tiene una versión vigente (`aprobado`), la subida nueva NO la reemplaza: nace
 *   «pendiente de verificación» (`en_revision` con `reemplaza_a_id`) y la vigente sigue valiendo hasta que un
 *   administrador la apruebe. Si no hay vigente, la subida es libre: reemplaza a la que nadie revisó todavía.
 * - Anular: su dueño retira una versión sin revisar; una versión que reemplaza a una vigente se puede retirar siempre
 *   (es cancelar el pedido), y una primera versión solo mientras la cuenta no está aprobada.
 * - Reemplazar: cualquier versión que no sea historia admite una subida nueva.
 */
final class ReglasDeVersionesDeDocumento
{
    /** Una subida nueva queda pendiente de verificación (no reemplaza) si ya hay una versión vigente. */
    public static function subidaQuedaPendiente(bool $hayVigente): bool
    {
        return $hayVigente;
    }

    public static function puedeAnular(EstadoDocumento $estado, bool $reemplazaAUnaVigente, bool $cuentaAprobada): bool
    {
        if ($estado !== EstadoDocumento::EnRevision) {
            return false;
        }

        return $reemplazaAUnaVigente || ! $cuentaAprobada;
    }

    public static function puedeReemplazar(EstadoDocumento $estado): bool
    {
        return ! $estado->esHistoria();
    }
}
