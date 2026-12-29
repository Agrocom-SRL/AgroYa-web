<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Marca una ruta que no escribe la sesión ({@see IniciarSesionDelPanel}). No toca la autenticación ni los permisos. */
final class SesionDeSoloLectura
{
    public const MARCA = 'sesion.solo-lectura';

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(self::MARCA, true);

        return $next($request);
    }
}
