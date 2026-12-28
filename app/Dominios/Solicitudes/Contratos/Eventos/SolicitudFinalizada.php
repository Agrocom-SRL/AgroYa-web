<?php

namespace App\Dominios\Solicitudes\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio (ADR 0102): una de las partes marcó «Trabajo terminado», o un administrador lo finalizó (ADR 0104), y la solicitud pasó a
 * `finalizada` con su monto final congelado. La negociación avisa a la contraparte de quien finalizó (a las dos si fue un administrador)
 * y sincroniza la pantalla de las dos. DTO de primitivos.
 */
final readonly class SolicitudFinalizada implements ShouldDispatchAfterCommit
{
    /** @param  string  $finalizadaPor  `proveedor`, `administrador` (ADR 0104) o `cliente` desde una app 1.0.2 (obsoleto, ADR 0102). */
    public function __construct(
        public int $solicitudId,
        public int $clienteUsuarioId,
        public ?int $proveedorId,
        public string $montoFinal,
        public string $finalizadaPor,
    ) {}
}
