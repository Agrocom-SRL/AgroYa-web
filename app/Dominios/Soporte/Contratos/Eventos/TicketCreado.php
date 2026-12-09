<?php

namespace App\Dominios\Soporte\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: una persona abrió un ticket de soporte. Avisa a soporte. DTO de primitivos. */
final readonly class TicketCreado implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $ticketId,
        public string $categoria,
        public string $app,
    ) {}
}
