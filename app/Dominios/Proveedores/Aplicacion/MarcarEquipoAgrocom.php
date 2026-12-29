<?php

namespace App\Dominios\Proveedores\Aplicacion;

use App\Dominios\Proveedores\Dominio\TipoProveedor;
use App\Dominios\Proveedores\Infraestructura\Eloquent\Proveedor;

/**
 * La oficina marca o quita la cuenta de un operador del equipo Agrocom (ADR 0119). Solo sobre un `independiente`; no cambia su
 * estado ni sus requisitos de aprobación. El cambio queda en la bitácora (la registra el modelo) y repetirlo no hace nada.
 */
final class MarcarEquipoAgrocom
{
    /** `false` si el proveedor no admite la marca (no es `independiente`). */
    public function ejecutar(int $proveedorId, bool $marca): bool
    {
        $proveedor = Proveedor::query()->findOrFail($proveedorId);

        if ($proveedor->tipo !== TipoProveedor::Independiente) {
            return false;
        }

        $proveedor->es_de_agrocom = $marca;
        $proveedor->save();

        return true;
    }
}
