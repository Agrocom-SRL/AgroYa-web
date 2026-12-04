<?php

namespace App\Dominios\Solicitudes\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio (ADR 0052): una de las dos partes rescindió un servicio adjudicado o
 * en ejecución y la solicitud pasó a `cancelada`. La negociación cierra la oferta
 * adjudicada, libera la ubicación del operador y avisa a la contraparte. `rescindidaPor` es
 * `cliente` o `proveedor`. DTO de primitivos.
 */
final readonly class SolicitudRescindida implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $solicitudId,
        public int $clienteId,
        public int $clienteUsuarioId,
        public ?int $proveedorId,
        public string $estadoPrevio,
        public string $rescindidaPor,
        public string $motivo,
    ) {}
}
