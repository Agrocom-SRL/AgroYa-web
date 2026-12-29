<?php

namespace App\Dominios\Soporte\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: la persona reabrió su ticket, vuelve a pedir ayuda (ADR 0110). `reaperturaId` distingue cada vez. DTO de primitivos. */
final readonly class TicketReabierto implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $ticketId,
        public int $reaperturaId,
        public int $usuarioId,
    ) {}
}
