<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\LecturaCultivos;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Cultivo;

/** Lectura del catálogo de cultivos (ver {@see LecturaCultivos}). */
final class LecturaCultivosEloquent implements LecturaCultivos
{
    /** {@inheritDoc} */
    public function activos(): array
    {
        return Cultivo::query()
            ->where('activo', true)
            ->orderByRaw("case when categoria = 'pastura' then 1 else 0 end")
            ->orderByRaw('lower(nombre)')
            ->orderBy('id')
            ->get(['id', 'nombre', 'categoria'])
            ->map(static fn (Cultivo $cultivo): array => ['id' => (int) $cultivo->id, 'nombre' => $cultivo->nombre, 'categoria' => $cultivo->categoria->value])
            ->values()
            ->all();
    }
}
