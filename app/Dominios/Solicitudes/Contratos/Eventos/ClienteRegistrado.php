<?php

namespace App\Dominios\Solicitudes\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: un cliente se registró desde la app y espera revisión (ADR 0110). DTO de primitivos. */
final readonly class ClienteRegistrado implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $clienteId,
        public int $usuarioId,
    ) {}
}
