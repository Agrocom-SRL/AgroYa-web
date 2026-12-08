<?php

namespace App\Dominios\Soporte\Contratos\Eventos;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** Hecho de dominio: soporte escribió en el hilo de un ticket. Avisa a su autor, en la campana de la app. DTO de primitivos. */
final readonly class TicketRespondido implements ShouldDispatchAfterCommit
{
    public function __construct(
        public int $ticketId,
        public int $mensajeId,
        public int $usuarioId,
    ) {}
}
