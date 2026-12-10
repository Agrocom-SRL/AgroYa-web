<?php

namespace App\Dominios\Soporte\Contratos;

/**
 * Lo que otros módulos leen de los tickets de soporte de un servicio sin importar sus modelos (ADR 0003, regla 2): si hay
 * uno sin cerrar sobre esa solicitud, que es lo que abre la lectura del chat por el personal (ADR 0047, enmienda del
 * 2026-12-09).
 */
interface TicketsDelServicio
{
    /** El ticket sin cerrar más reciente sobre la solicitud, o `null`. */
    public function abiertoDe(int $solicitudId): ?int;
}
