<?php

namespace App\Dominios\Negociacion\Contratos;

/** Sobre qué solicitudes tienen unos equipos una oferta `vigente` (ADR 0119: no se separa a quien negocia). */
interface OfertasAbiertasDeEquipos
{
    /**
     * @param  list<int>  $equipoIds
     * @return list<int> ids de solicitud, sin repetir
     */
    public function solicitudesDe(array $equipoIds): array;
}
