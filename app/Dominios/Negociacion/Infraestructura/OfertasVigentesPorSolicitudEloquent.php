<?php

namespace App\Dominios\Negociacion\Infraestructura;

use App\Dominios\Negociacion\Contratos\OfertasVigentesPorSolicitud;
use App\Dominios\Negociacion\Dominio\EstadoOferta;
use App\Dominios\Negociacion\Infraestructura\Eloquent\Oferta;

/** @see OfertasVigentesPorSolicitud */
final class OfertasVigentesPorSolicitudEloquent implements OfertasVigentesPorSolicitud
{
    public function contar(array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        return Oferta::query()
            ->whereIn('solicitud_id', $solicitudIds)
            ->where('estado', EstadoOferta::Vigente->value)
            ->selectRaw('solicitud_id, count(*) as total')
            ->groupBy('solicitud_id')
            ->pluck('total', 'solicitud_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }
}
