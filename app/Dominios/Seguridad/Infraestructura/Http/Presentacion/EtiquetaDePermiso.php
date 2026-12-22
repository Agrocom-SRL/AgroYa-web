<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Presentacion;

use Illuminate\Support\Facades\Lang;

/**
 * Punto único que traduce un código técnico de `sec_permisos`
 * (`modulo.entidad.accion`) a su nombre legible, para las pantallas de
 * Sistema › Roles (`/panel/roles/{id}` y `/panel/roles/{id}/permisos`).
 *
 * El catálogo vive en `lang/es/permisos.php` como arreglo PLANO (no
 * anidado): los códigos llevan puntos, y leerlos con `__('permisos.<código>')`
 * los interpretaría como rutas de anidación en vez de una sola clave. Por
 * eso acá se lee el nodo `permisos.nombres` completo (dos segmentos, sin
 * conflicto) y se busca el código como clave de ese arreglo.
 *
 * Nunca revienta: si el catálogo no trae una entrada (permiso nuevo sin
 * etiqueta todavía), cae al código técnico — nunca a una cadena vacía ni a
 * una excepción. La compuerta que evita que eso pase inadvertido es
 * `tests/Unit/Seguridad/EtiquetasDePermisosTest.php`.
 */
final class EtiquetaDePermiso
{
    /** Nombre legible de un código de permiso, o el código si no está catalogado. */
    public static function nombre(string $codigo): string
    {
        $nombres = Lang::has('permisos.nombres') ? trans('permisos.nombres') : [];

        $nombre = is_array($nombres) ? ($nombres[$codigo] ?? null) : null;

        return is_string($nombre) ? $nombre : $codigo;
    }

    /**
     * Nombre legible del módulo de un código de permiso (su primer segmento,
     * `modulo.entidad.accion`), o el prefijo tal cual si no está catalogado.
     */
    public static function modulo(string $codigo): string
    {
        $prefijo = explode('.', $codigo)[0];

        $modulos = Lang::has('permisos.modulos') ? trans('permisos.modulos') : [];

        $nombre = is_array($modulos) ? ($modulos[$prefijo] ?? null) : null;

        return is_string($nombre) ? $nombre : $prefijo;
    }

    /**
     * Etiqueta corta de un chip de acción (última palabra de un código de permiso),
     * o humanizado del último segmento si no está en el catálogo (guiones bajos
     * → espacios, primer carácter mayúscula).
     */
    public static function accion(string $codigo): string
    {
        $acciones = Lang::has('permisos.acciones') ? trans('permisos.acciones') : [];

        $etiqueta = is_array($acciones) ? ($acciones[$codigo] ?? null) : null;

        if (is_string($etiqueta)) {
            return $etiqueta;
        }

        // Humanizar: último segmento con guiones bajos → espacios, capitalizar.
        $segmento = explode('.', $codigo);
        $accion = end($segmento);

        return mb_convert_case(str_replace('_', ' ', $accion), MB_CASE_TITLE);
    }
}
