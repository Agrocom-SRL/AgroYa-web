<?php

namespace App\Dominios\Seguridad\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: una cuenta pidió cambiar sus datos personales (ADR 0110). DTO de primitivos. */
final readonly class CambioDeDatosSolicitado implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $solicitudId,
        public int $usuarioId,
    ) {}
}
