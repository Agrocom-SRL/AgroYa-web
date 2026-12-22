<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de una ruta obsoleta que sigue respondiendo igual mientras conviva con su sucesora (ADR 0100,
 * puntos E.2/E.3 y fase F-D — hoy `/api/proveedores/documentos*`, que delega en `Verificacion` sin cambiar
 * su forma): `Deprecation: true` y `Link: <sucesora>; rel="successor-version"` con la ruta que la reemplaza.
 *
 * Sin `Sunset` (la cabecera que anuncia cuándo deja de responder): todavía no hay fecha de retiro, porque el
 * ADR 0100 decide que el retiro depende de que la versión mínima de la app (ADR 0099, punto 1) deje de
 * admitir la versión que todavía llama a esta ruta, no de un calendario fijo (ADR 0100, «Pendiente por
 * decidir», punto 2); agregar `Sunset` con una fecha inventada sería un dato falso.
 */
final class MarcarRutaObsoleta
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, string $sucesora): Response
    {
        $respuesta = $next($request);

        $respuesta->headers->set('Deprecation', 'true');
        $respuesta->headers->set('Link', '<'.$sucesora.'>; rel="successor-version"');

        return $respuesta;
    }
}
