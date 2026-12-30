<?php

namespace App\Dominios\Negociacion\Contratos;

/** El trabajo que hoy limita lo que la cuenta puede tomar (ADR 0118). Solo se le muestra a la propia cuenta, nunca al cliente. */
interface TrabajoEnMarcha
{
    /** @return array{solicitud_id: int, inicio: string|null, puede_ofertar_hasta: string|null}|null `null` sin trabajo en marcha. */
    public function de(int $usuarioId): ?array;
}
