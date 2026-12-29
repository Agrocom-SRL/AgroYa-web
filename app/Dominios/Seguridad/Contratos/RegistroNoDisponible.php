<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/** El rechazo de un dato de una cuenta vetada: neutro y sin código, con la misma forma que cualquier rechazo de validación. */
final class RegistroNoDisponible extends RuntimeException
{
    /** @param  list<string>  $limites  contadores que suma este rechazo. */
    public function __construct(private readonly array $limites = [], ?string $mensaje = null)
    {
        parent::__construct($mensaje ?? __('seguridad.errores.registro_no_disponible'));
    }

    public static function paraLaOficina(): self
    {
        return new self([], __('seguridad.errores.registro_vetado_oficina'));
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        // Se cuenta aquí, con la transacción ya deshecha: el contador no se revierte con ella.
        foreach ($this->limites as $limite) {
            RateLimiter::hit($limite, 86400);
        }

        return $request->expectsJson() || $request->is('api/*')
            ? new JsonResponse(['message' => $this->getMessage(), 'errors' => ['telefono' => [$this->getMessage()]]], 422)
            : back()->withInput()->withErrors(['telefono' => $this->getMessage()]);
    }
}
