<?php

namespace App\Dominios\Reclamos\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: una de las partes escribió en un reclamo (ADR 0110). DTO de primitivos. */
final readonly class ReclamoConRespuesta implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $reclamoId,
        public int $mensajeId,
        public int $usuarioId,
    ) {}
}
