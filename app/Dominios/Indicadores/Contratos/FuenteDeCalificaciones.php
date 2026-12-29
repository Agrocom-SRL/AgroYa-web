<?php

namespace App\Dominios\Indicadores\Contratos;

use DateTimeInterface;

interface FuenteDeCalificaciones
{
    /** @return list<CalificacionRecibida> las visibles recibidas desde esa fecha. */
    public function recibidas(SujetoDelIndicador $sujeto, DateTimeInterface $desde): array;
}
