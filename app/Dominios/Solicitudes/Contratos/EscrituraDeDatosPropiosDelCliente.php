<?php

namespace App\Dominios\Solicitudes\Contratos;

/**
 * Escritura de los datos propios del cliente que «Mis datos» (`PATCH /api/cuenta/mis-datos`, Seguridad) permite
 * cambiar sin pasar por una solicitud de cambio de datos. Seguridad no escribe `sol_clientes`: lo pide por acá
 * (ADR 0003, regla 2).
 */
interface EscrituraDeDatosPropiosDelCliente
{
    /**
     * Actualiza la empresa de referencia opcional (ADR 0096, punto 3) del cliente de la cuenta; no hace nada
     * si la cuenta no tiene ficha de cliente. Deja su propia bitácora de auditoría (el modelo la registra).
     */
    public function actualizarEmpresa(int $usuarioId, ?string $empresa, int $autorId): void;
}
