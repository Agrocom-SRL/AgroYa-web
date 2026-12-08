<?php

namespace App\Dominios\Negociacion\Infraestructura;

use App\Dominios\Negociacion\Contratos\OfertaVigenteDelProveedor;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;

/** @see OfertaVigenteDelProveedor */
final class OfertaVigenteDelProveedorEloquent implements OfertaVigenteDelProveedor
{
    public function existe(int $solicitudId, int $proveedorId): bool
    {
        return Oferta::query()
            ->where('solicitud_id', $solicitudId)
            ->where('proveedor_id', $proveedorId)
            ->where('estado', EstadoOferta::Vigente->value)
            ->exists();
    }
}
