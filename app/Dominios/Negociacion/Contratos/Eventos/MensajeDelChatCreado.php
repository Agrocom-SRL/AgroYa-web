<?php

namespace App\Dominios\Negociacion\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Se creó un mensaje en el chat (texto, foto o línea de sistema) entre el cliente y el proveedor adjudicado.
 * Lleva el recurso ya presentado (el mismo del `GET /api/solicitudes/{id}/mensajes`). DTO de primitivos.
 */
final readonly class MensajeDelChatCreado implements ShouldDispatchAfterCommit
{
    /** @param  array<string, mixed>  $mensaje */
    public function __construct(
        public int $solicitudId,
        public int $proveedorId,
        public array $mensaje,
    ) {}
}
