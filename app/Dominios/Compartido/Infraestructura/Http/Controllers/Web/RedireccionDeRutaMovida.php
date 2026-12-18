<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Controllers\Web;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * `GET` de una URL del panel que se mudó (reorganización del panel, fase 1: `docs/diseno/reorganizacion-panel.md` §3):
 * responde `301` a la URL nueva con el mismo resto del camino y la misma query string, para que los marcadores, los
 * correos ya enviados y los avisos guardados con la URL vieja sigan funcionando. Solo `GET`: un `301` convierte el
 * método en `GET`, así que los `POST`, `PUT` y `DELETE` se renombraron junto con sus formularios.
 *
 * La URL nueva sale de la propia ruta (`->defaults('destino', …)`), nunca de la petición: no hay redirección abierta.
 */
final class RedireccionDeRutaMovida
{
    public function __invoke(Request $request): RedirectResponse
    {
        $ruta = $request->route();
        $destino = is_object($ruta) ? (string) $ruta->parameter('destino') : '/panel';
        $resto = is_object($ruta) ? (string) $ruta->parameter('resto', '') : '';

        $url = rtrim($destino, '/').($resto !== '' ? '/'.$resto : '');
        $query = $request->getQueryString();

        return new RedirectResponse($url.($query !== null && $query !== '' ? '?'.$query : ''), 301);
    }
}
