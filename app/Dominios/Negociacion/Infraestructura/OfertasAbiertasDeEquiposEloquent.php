<?php

namespace App\Dominios\Negociacion\Infraestructura;

use App\Dominios\Negociacion\Contratos\OfertasAbiertasDeEquipos;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;

final class OfertasAbiertasDeEquiposEloquent implements OfertasAbiertasDeEquipos
{
    public function solicitudesDe(array $equipoIds): array
    {
        return array_values(array_map('intval', Oferta::query()
            ->whereIn('equipo_id', $equipoIds)
            ->where('estado', EstadoOferta::Vigente->value)
            ->distinct()
            ->orderBy('solicitud_id')
            ->pluck('solicitud_id')
            ->all()));
    }
}
