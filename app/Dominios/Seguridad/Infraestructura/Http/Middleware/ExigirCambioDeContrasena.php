<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Middleware;

use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Primer ingreso al panel web (ADR 0083): mientras `sec_usuarios.contrasena_cambiada_en` sea NULL, ninguna página del
 * panel abre; todas mandan a «Cambia tu contraseña». Va después de `auth:interno` y solo en las rutas del panel
 * (`routes/web.php`): la API de las apps nunca lo usa. La pantalla de cambio, su POST y el cierre de sesión quedan fuera
 * del grupo que lo lleva.
 *
 * Solo cuenta la cuenta guardada (`exists`): el guard de sesión siempre la lee de la base; un `SecUser` armado en memoria
 * (dobles de prueba) no tiene la columna y no se trata como pendiente.
 */
final class ExigirCambioDeContrasena
{
    public const RUTA_CAMBIO = 'panel.cambiar-contrasena';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var SecUser|null $usuario */
        $usuario = $request->user('interno');

        if ($usuario === null || ! $usuario->exists || $usuario->contrasena_cambiada_en !== null) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('seguridad.cambiar_contrasena.requerido'),
                'destino' => route(self::RUTA_CAMBIO),
            ], 409);
        }

        return redirect()->route(self::RUTA_CAMBIO);
    }
}
