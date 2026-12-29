<?php

namespace App\Dominios\Negociacion\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: una cuenta reportó algo del chat (ADR 0110). DTO de primitivos. */
final readonly class ReporteDelChatAbierto implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $reporteId,
        public int $solicitudId,
        public int $usuarioId,
    ) {}
}
