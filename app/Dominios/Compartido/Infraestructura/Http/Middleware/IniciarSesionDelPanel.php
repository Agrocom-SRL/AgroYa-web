<?php

namespace App\Dominios\Compartido\Infraestructura\Http\Middleware;

use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * La sesión de siempre, salvo en las rutas marcadas con {@see SesionDeSoloLectura} (las fotos y adjuntos del panel): ahí
 * se lee pero no se guarda. Una pantalla pide muchas a la vez y cada una escribiría la sesión entera tal como la leyó al
 * empezar, borrando los pasos de «Volver» que se apilaron entretanto. Si el id cambió (ingreso con «Recordarme», cierre
 * o regeneración) sí se guarda.
 *
 * Con el mismo id tampoco se envía la cookie de sesión: una foto que responde después del cierre devolvería la vieja.
 */
final class IniciarSesionDelPanel extends StartSession
{
    protected function storeCurrentUrl(Request $request, $session)
    {
        if (! $this->soloLectura($request)) {
            parent::storeCurrentUrl($request, $session);
        }
    }

    protected function addCookieToResponse(Response $response, Session $session)
    {
        if (! $this->soloLectura(request())) {
            parent::addCookieToResponse($response, $session);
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
