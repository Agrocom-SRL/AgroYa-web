<?php

namespace App\Dominios\Proveedores\Infraestructura;

use App\Dominios\Proveedores\Contratos\EscrituraDeDatosPropiosDelProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/**
 * Implementación Eloquent de {@see EscrituraDeDatosPropiosDelProveedor}. Solo toca al titular (`usuario_titular_id`):
 * un operador de una empresa no tiene fila de proveedor propia, así que no hay nada que actualizar para él.
 */
final class EscrituraDeDatosPropiosDelProveedorEloquent implements EscrituraDeDatosPropiosDelProveedor
{
    public function actualizarEmpresa(int $usuarioId, ?string $empresa, int $autorId): void
    {
        $proveedor = Proveedor::query()->where('usuario_titular_id', $usuarioId)->first();

        if ($proveedor === null) {
            return;
        }

        $proveedor->empresa = $empresa;
        $proveedor->updated_by = $autorId;
        $proveedor->save();
    }
}
