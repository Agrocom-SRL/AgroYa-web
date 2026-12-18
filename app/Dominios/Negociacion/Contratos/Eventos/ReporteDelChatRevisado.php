<?php

namespace App\Dominios\Negociacion\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Hecho de dominio: soporte resolvió un reporte del chat. Avisa solo a quien reportó que se revisó; a propósito no lleva la
 * resolución ni el motivo, para no revelar si hubo sanción a la otra parte. DTO de primitivos.
 */
final readonly class ReporteDelChatRevisado implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $reporteId,
        public int $solicitudId,
        public int $reportanteUsuarioId,
    ) {}
}
