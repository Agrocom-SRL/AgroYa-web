<?php

namespace App\Dominios\Soporte\Infraestructura;

use App\Dominios\Soporte\Contratos\LecturaTicketsDeLaWeb;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;

final class LecturaTicketsDeLaWebEloquent implements LecturaTicketsDeLaWeb
{
    public function nombre(int $ticketId): ?string
    {
        $ticket = Ticket::query()->find($ticketId);

        return $ticket !== null && $ticket->esDeLaWeb() ? (string) $ticket->contacto_nombre : null;
    }
}
