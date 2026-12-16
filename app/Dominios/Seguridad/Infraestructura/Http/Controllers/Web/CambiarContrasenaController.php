<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Controllers\Web;

use App\Dominios\Seguridad\Aplicacion\CambiarContrasenaDelPrimerIngreso;
use App\Dominios\Seguridad\Dominio\Excepciones\ContrasenaActualIncorrecta;
use App\Dominios\Seguridad\Infraestructura\Eloquent\SecUser;
use App\Dominios\Seguridad\Infraestructura\Http\Middleware\ExigirCambioDeContrasena;
use App\Dominios\Seguridad\Infraestructura\Http\Requests\CambiarContrasenaPrimerIngresoRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * `GET/POST /panel/cambiar-contrasena` (ADR 0083): pantalla del cambio obligatorio de contraseña del primer ingreso.
 * Hasta que la cuenta la cambia, {@see ExigirCambioDeContrasena}
 * manda acá cualquier otra página del panel. Adaptador delgado sobre {@see CambiarContrasenaDelPrimerIngreso}.
 */
final class CambiarContrasenaController
{
    public function create(Request $request): View|RedirectResponse
    {
        /** @var SecUser $usuario */
        $usuario = $request->user('interno');

        if ($usuario->contrasena_cambiada_en !== null) {
            return redirect()->route('sitio.inicio');
        }

        return view('seguridad::pages.cambiar-contrasena', [
            'accion' => route('panel.cambiar-contrasena.store'),
        ]);
    }

    public function store(CambiarContrasenaPrimerIngresoRequest $request, CambiarContrasenaDelPrimerIngreso $cambiar): RedirectResponse
    {
        /** @var SecUser $usuario */
        $usuario = $request->user('interno');
        /** @var array{password_actual: string, password: string} $datos */
        $datos = $request->validated();

        try {
            $cambiar->ejecutar($usuario, $request->session()->getId(), $datos['password_actual'], $datos['password']);
        } catch (ContrasenaActualIncorrecta $excepcion) {
            throw ValidationException::withMessages(['password_actual' => [$excepcion->getMessage()]]);
        }

        $request->session()->regenerate();

        return redirect()
            ->route('sitio.inicio')
            ->with('estado', __('seguridad.cambiar_contrasena.actualizada'));
    }
}
