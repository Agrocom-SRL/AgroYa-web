<?php

namespace App\Dominios\Seguridad\Contratos;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Una de las cuentas dejó de estar habilitada mientras se hacía el pedido. */
final class CuentaNoVigente extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(__('seguridad.errores.cuenta_no_vigente'));
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'codigo' => 'cuenta_no_aprobada'], 403);
    }
}
