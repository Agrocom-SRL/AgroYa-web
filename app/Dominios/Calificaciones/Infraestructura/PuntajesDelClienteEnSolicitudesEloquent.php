<?php

namespace App\Dominios\Calificaciones\Infraestructura;

use App\Dominios\Calificaciones\Contratos\PuntajesDelClienteEnSolicitudes;
use App\Dominios\Calificaciones\Dominio\AutorCalificacion;
use App\Dominios\Calificaciones\Infraestructura\Eloquent\Calificacion;

/** @see PuntajesDelClienteEnSolicitudes */
final class PuntajesDelClienteEnSolicitudesEloquent implements PuntajesDelClienteEnSolicitudes
{
    public function deLasSolicitudes(int $clienteId, array $solicitudIds): array
    {
        if ($solicitudIds === []) {
            return [];
        }

        return Calificacion::query()
            ->where('cliente_id', $clienteId)
            ->where('autor_rol', AutorCalificacion::Cliente->value)
            ->whereIn('solicitud_id', $solicitudIds)
            ->orderBy('id')
            ->pluck('estrellas', 'solicitud_id')
            ->map(fn ($estrellas): int => (int) $estrellas)
            ->all();
    }
}
