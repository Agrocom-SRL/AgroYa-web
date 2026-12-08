<?php

namespace App\Dominios\Negociacion\Contratos;

/** Si un proveedor tiene hoy una oferta en estado `vigente` sobre una solicitud (lo que decide quién oye el canal de la solicitud). */
interface OfertaVigenteDelProveedor
{
    public function existe(int $solicitudId, int $proveedorId): bool;
}
