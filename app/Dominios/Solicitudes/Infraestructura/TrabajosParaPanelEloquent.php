<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\TrabajosParaPanel;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;

final class TrabajosParaPanelEloquent implements TrabajosParaPanel
{
    public function totalDeEquipos(array $equipoIds): int
    {
        return $equipoIds === [] ? 0 : SolicitudServicio::query()->whereIn('equipo_id', $equipoIds)->count();
    }

    public function deEquipos(array $equipoIds): array
    {
        if ($equipoIds === []) {
            return [];
        }

        return array_values(SolicitudServicio::query()
            ->whereIn('equipo_id', $equipoIds)
            ->with(['terreno.fotos'])
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(static fn (SolicitudServicio $solicitud): array => [
                'id' => $solicitud->id,
                'propiedad' => $solicitud->terreno->nombre,
                'estado' => $solicitud->estado->value,
                'tono' => $solicitud->estado->tono(),
                'hectareas' => (string) $solicitud->hectareas_solicitadas,
                'equipo_id' => (int) $solicitud->equipo_id,
                'foto_id' => $solicitud->terreno->fotos->first()?->id,
            ])
            ->all());
    }
}
