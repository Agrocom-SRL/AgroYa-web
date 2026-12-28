<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Middleware;

use App\Dominios\Compartido\Aplicacion\VersionDeLasApps;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Actualización forzada (ADR 0099, paso 1): si la app declara `X-App`, `X-App-Plataforma` y `X-App-Version` y su
 * versión es menor que la mínima de esa app y plataforma, responde `426 actualizacion_requerida`. Con una app o
 * plataforma desconocida o con una versión ilegible, deja pasar.
 *
 * Sin ninguna de las tres cabeceras (apps 1.0.1 y anteriores) deja pasar, salvo con `apps.bloquear_sin_cabeceras`
 * encendido (ADR 0106): entonces responde el mismo 426, solo en el acceso y en las rutas con token de dispositivo.
 */
final class ExigirVersionMinimaDeLaApp
{
    /** Rutas sin token que solo usan las apps: el código por correo, la entrada y los dos registros. */
    private const array RUTAS_DE_ACCESO = [
        'api.verificacion-celular.*',
        'api.sesion.por-celular',
        'api.clientes.registro-por-celular',
        'api.proveedores.registro-por-celular',
    ];

    public function __construct(private readonly VersionDeLasApps $versiones) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('api.apps.version')) {
            return $next($request);
        }

        if ($this->sinCabeceras($request)) {
            return $this->versiones->bloqueaSinCabeceras() && $this->esSoloDeLasApps($request)
                ? $this->actualizacionRequerida(null, null)
                : $next($request);
        }

        $app = strtolower(trim((string) $request->header('X-App')));
        $plataforma = strtolower(trim((string) $request->header('X-App-Plataforma')));
        $version = (string) $request->header('X-App-Version');

        if (
            ! in_array($app, VersionDeLasApps::APPS, true)
            || ! in_array($plataforma, VersionDeLasApps::PLATAFORMAS, true)
            || ! $this->versiones->esMenorQueLaMinima($app, $plataforma, $version)
        ) {
            return $next($request);
        }

        $datos = $this->versiones->de($app, $plataforma);

        return $this->actualizacionRequerida(VersionDeLasApps::leer($datos['minima']), $datos['url_tienda']);
    }

    /** Ninguna de las tres: la 1.0.2 siempre envía `X-App`, aunque no logre leer su versión. */
    private function sinCabeceras(Request $request): bool
    {
        return ! $request->hasHeader('X-App')
            && ! $request->hasHeader('X-App-Plataforma')
            && ! $request->hasHeader('X-App-Version');
    }

    /**
     * El acceso y las rutas con token de dispositivo. Quedan fuera los archivos por URL firmada, los catálogos y los
     * textos legales públicos (no llevan token) y la firma de los canales en vivo.
     */
    private function esSoloDeLasApps(Request $request): bool
    {
        if ($request->routeIs('api.broadcasting.auth')) {
            return false;
        }

        return $request->routeIs(self::RUTAS_DE_ACCESO)
            || in_array('auth:sanctum', $request->route()?->gatherMiddleware() ?? [], true);
    }

    private function actualizacionRequerida(?string $minima, ?string $urlTienda): Response
    {
        return response()->json([
            'message' => __('http.actualizacion_requerida'),
            'codigo' => 'actualizacion_requerida',
            'minima' => $minima,
            'url_tienda' => $urlTienda,
        ], 426);
    }
}
