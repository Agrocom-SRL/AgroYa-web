<?php

namespace App\Dominios\Calificaciones\Contratos;

/**
 * El cumplimiento de un cliente o de un proveedor (ADR 0057, punto 6): trabajos terminados sobre los últimos trabajos
 * cerrados (terminados o rescindidos por esa parte, sin contar las rescisiones exoneradas, trasladadas ni de mutuo acuerdo),
 * visible desde 5 trabajos. Lo ven las dos partes: el cliente del proveedor en las ofertas y el operador del cliente antes de ofertar.
 */
interface CumplimientoDeLasPartes
{
    /**
     * @param  int|null  $cuentaUsuarioId  la cuenta a la que se le mira la prioridad baja (insignia de cumplimiento bajo).
     * @return array{porcentaje: ?string, trabajos: int, nivel: string} `nivel`: `nuevo` (aún sin 5 trabajos), `normal` o `bajo`.
     */
    public function deCliente(int $clienteId, ?int $cuentaUsuarioId = null): array;

    /** @return array{porcentaje: ?string, trabajos: int, nivel: string} */
    public function deProveedor(int $proveedorId, ?int $cuentaUsuarioId = null): array;
}
