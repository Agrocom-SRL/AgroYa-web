<?php

namespace App\Dominios\Solicitudes\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio (ADR 0052): el cliente dio por finalizado el servicio y la solicitud
 * pasó a `finalizada` con su monto final congelado. La negociación avisa a las dos partes
 * y elimina la última ubicación del operador. DTO de primitivos.
 */
final readonly class SolicitudFinalizadaPorCliente implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $solicitudId,
        public int $clienteUsuarioId,
        public ?int $proveedorId,
        public string $montoFinal,
    ) {}
}
