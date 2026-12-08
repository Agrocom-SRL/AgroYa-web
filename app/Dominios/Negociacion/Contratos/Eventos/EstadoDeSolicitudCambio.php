<?php

namespace App\Dominios\Negociacion\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * La pantalla de una solicitud cambió (estado de pantalla, no un aviso): lo emite `Avisador` ante cada hecho
 * de la negociación, antes del filtro de preferencias de aviso, con todos los usuarios afectados. DTO de primitivos.
 */
final readonly class EstadoDeSolicitudCambio implements ShouldDispatchAfterCommit
{
    /** @param  list<int>  $usuarios */
    public function __construct(
        public int $solicitudId,
        public string $tipo,
        public string $estado,
        public bool $rescindida,
        public array $usuarios,
        public string $ocurridoEn,
    ) {}
}
