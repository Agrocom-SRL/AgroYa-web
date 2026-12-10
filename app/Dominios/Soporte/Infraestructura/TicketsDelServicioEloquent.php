<?php

namespace App\Dominios\Soporte\Infraestructura;

use App\Dominios\Soporte\Contratos\TicketsDelServicio;
use App\Dominios\Soporte\Dominio\EstadoTicket;
use App\Dominios\Soporte\Infraestructura\Eloquent\Ticket;

/** @see TicketsDelServicio */
final class TicketsDelServicioEloquent implements TicketsDelServicio
{
    public function abiertoDe(int $solicitudId): ?int
    {
        $id = Ticket::query()
            ->where('solicitud_id', $solicitudId)
            ->where('estado', '!=', EstadoTicket::Cerrado->value)
            ->orderByDesc('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }
}
