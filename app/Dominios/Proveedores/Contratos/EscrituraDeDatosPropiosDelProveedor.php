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
     * Actualiza la empresa de referencia opcional (ADR 0096, punto 3) del proveedor del que la cuenta es
     * titular; no hace nada si la cuenta no es titular de ningún proveedor (un operador de una empresa no tiene
     * una propia que editar). Deja su propia bitácora de auditoría (el modelo la registra).
     */
    public function actualizarEmpresa(int $usuarioId, ?string $empresa, int $autorId): void;
}
