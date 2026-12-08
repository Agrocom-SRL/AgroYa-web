<?php

namespace App\Dominios\Proveedores\Contratos;

/** Lectura del registro de proveedor de la propia cuenta para «Mis datos». */
interface LecturaDeDatosPropiosDelProveedor
{
    /** Los datos de la cuenta como titular de un proveedor o como operador de uno; `null` si no es ninguno. */
    public function de(int $usuarioId): ?DatosPropiosDelProveedor;
}
