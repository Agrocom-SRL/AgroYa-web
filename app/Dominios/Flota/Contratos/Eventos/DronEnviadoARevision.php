<?php

namespace App\Dominios\Flota\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: el titular registró un dron o subió una foto de él y espera revisión (ADR 0110). DTO de primitivos. */
final readonly class DronEnviadoARevision implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $dronId,
        public int $actorUsuarioId,
    ) {}
}
