<?php

namespace App\Dominios\Soporte\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: la persona contestó en su ticket. Avisa a soporte. DTO de primitivos. */
final readonly class TicketConRespuesta implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $ticketId,
        public int $mensajeId,
    ) {}
}
