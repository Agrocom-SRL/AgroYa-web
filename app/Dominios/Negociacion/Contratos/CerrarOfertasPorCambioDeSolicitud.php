<?php

namespace App\Dominios\Negociacion\Contratos;

/**
 * Cierra las ofertas vigentes de una solicitud cuando el cliente cambia lo de fondo (ADR 0065). Corre dentro de la transacción de
 * quien lo llama, que ya bloqueó la fila de la solicitud (invariante 12): bloquea las ofertas, las pasa a `cerrada` por la máquina
 * de estados de la oferta y, si no queda ninguna, devuelve la solicitud a `abierta`. No avisa: el aviso sale al confirmar.
 */
interface CerrarOfertasPorCambioDeSolicitud
{
    /** @return list<int> los proveedores a los que se les cerró una oferta vigente. */
    public function cerrar(int $solicitudId, string $motivo): array;
}
