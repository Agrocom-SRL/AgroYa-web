<?php

namespace App\Dominios\Proveedores\Contratos;

/**
 * Escritura de los datos propios del proveedor que «Mis datos» (`PATCH /api/cuenta/mis-datos`, Seguridad) permite
 * cambiar sin pasar por una solicitud de cambio de datos. Seguridad no escribe `prv_proveedores`: lo pide por acá
 * (ADR 0003, regla 2).
 */
interface EscrituraDeDatosPropiosDelProveedor
{
    /**
     * Mantiene el nombre visible al día con el de la persona de la cuenta (ADR 0115). No toca al proveedor `propio`.
     */
    public function actualizarNombre(int $usuarioId, string $nombre, int $autorId): void;
}
