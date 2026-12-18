<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Middleware;

use App\Dominios\Compartido\Aplicacion\VersionDeLasApps;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Actualización forzada (ADR 0099, paso 1): si la app declara `X-App`, `X-App-Plataforma` y `X-App-Version` y su
 * versión es menor que la mínima de esa app y plataforma, responde `426 actualizacion_requerida`. Sin las tres
 * cabeceras, con una app o plataforma desconocida o con una versión ilegible, deja pasar.
 */
final class ExigirVersionMinimaDeLaApp
{
    public function __construct(private readonly VersionDeLasApps $versiones) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $app = strtolower(trim((string) $request->header('X-App')));
        $plataforma = strtolower(trim((string) $request->header('X-App-Plataforma')));
        $version = (string) $request->header('X-App-Version');

        if (
            $request->routeIs('api.apps.version')
            || ! in_array($app, VersionDeLasApps::APPS, true)
            || ! in_array($plataforma, VersionDeLasApps::PLATAFORMAS, true)
            || ! $this->versiones->esMenorQueLaMinima($app, $plataforma, $version)
        ) {
            return $next($request);
        }

        $datos = $this->versiones->de($app, $plataforma);

        return response()->json([
            'message' => 'Tu versión de la app ya no es compatible. Actualízala para seguir usando AgroYa.',
            'codigo' => 'actualizacion_requerida',
            'minima' => VersionDeLasApps::leer($datos['minima']),
            'url_tienda' => $datos['url_tienda'],
        ], 426);
    }
}
