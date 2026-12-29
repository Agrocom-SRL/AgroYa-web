<?php

namespace App\Dominios\Seguridad\Infraestructura\Http\Middleware;

use App\Dominios\Seguridad\Contratos\CuentasVigentes;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Para lo que escribe una sola cuenta (publicar, escribir a soporte): el pedido corre con su fila bloqueada, así un veto o una
 * eliminación esperan a que termine o lo encuentran ya rechazado.
 */
final class ExigirCuentaVigente
{
    public function __construct(private readonly CuentasVigentes $cuentas) {}

    public function handle(Request $request, Closure $next): Response
    {
        return DB::transaction(function () use ($request, $next): Response {
            $this->cuentas->bloquear([(int) data_get($request->user(), 'id')]);

            return $next($request);
        });
    }
}
