<?php

namespace App\Dominios\Solicitudes\Contratos;

/** Los trabajos sin cerrar de unos equipos: adjudicados, en ejecución o en reclamo (ADR 0119). */
interface TrabajosAbiertosDeEquipos
{
    /**
     * @param  list<int>  $equipoIds
     * @return list<int> ids de solicitud
     */
    public function solicitudesDe(array $equipoIds): array;
}
