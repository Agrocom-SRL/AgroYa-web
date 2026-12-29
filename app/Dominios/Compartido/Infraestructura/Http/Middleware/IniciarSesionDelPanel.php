<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

/**
 * La sesión de siempre, salvo en las rutas marcadas con {@see SesionDeSoloLectura} (las fotos y adjuntos del panel): ahí
 * se lee pero no se guarda. Una pantalla pide muchas a la vez y cada una escribiría la sesión entera tal como la leyó al
 * empezar, borrando los pasos de «Volver» que se apilaron entretanto. Si el id cambió (ingreso con «Recordarme», cierre
 * o regeneración) sí se guarda.
 */
final class IniciarSesionDelPanel extends StartSession
{
    protected function storeCurrentUrl(Request $request, $session)
    {
        if (! $this->soloLectura($request)) {
            parent::storeCurrentUrl($request, $session);
        }
    }

    protected function saveSession($request)
    {
        if (! $this->soloLectura($request)) {
            parent::saveSession($request);
        }
    }

    private function soloLectura(Request $request): bool
    {
        $sesion = $this->manager->driver();

        return $request->attributes->has(SesionDeSoloLectura::MARCA)
            && $request->cookies->get($sesion->getName()) === $sesion->getId();
    }
}
