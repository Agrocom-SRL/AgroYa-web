<?php

namespace App\Dominios\Solicitudes\Infraestructura;

use App\Dominios\Solicitudes\Contratos\TrabajosAbiertosDeEquipos;
use App\Dominios\Solicitudes\Dominio\EstadoSolicitud;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;

final class TrabajosAbiertosDeEquiposEloquent implements TrabajosAbiertosDeEquipos
{
    public function solicitudesDe(array $equipoIds): array
    {
        return array_values(array_map('intval', SolicitudServicio::query()
            ->whereIn('equipo_id', $equipoIds)
            ->whereIn('estado', [EstadoSolicitud::Adjudicada->value, EstadoSolicitud::EnEjecucion->value, EstadoSolicitud::EnReclamo->value])
            ->orderBy('id')
            ->pluck('id')
            ->all()));
    }
}
