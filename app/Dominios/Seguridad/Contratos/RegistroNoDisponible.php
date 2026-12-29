<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** Respuesta neutra: nunca dice que hay un veto, solo lleva a Soporte. */
final class RegistroNoDisponible extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('seguridad.errores.registro_no_disponible'));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() || $request->is('api/*')
            ? new JsonResponse(['message' => $this->getMessage(), 'codigo' => 'registro_no_disponible'], 422)
            : back()->withInput()->withErrors(['telefono' => $this->getMessage()]);
    }
}
