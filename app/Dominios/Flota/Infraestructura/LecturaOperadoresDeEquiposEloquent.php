<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Flota\Contratos\LecturaOperadoresDeEquipos;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;

/** Lectura por lote del operador de cada equipo (ver {@see LecturaOperadoresDeEquipos}). */
final class LecturaOperadoresDeEquiposEloquent implements LecturaOperadoresDeEquipos
{
    public function operadoresDe(array $equipoIds): array
    {
        if ($equipoIds === []) {
            return [];
        }

        return Equipo::withTrashed()->whereIn('id', $equipoIds)->pluck('operador_id', 'id')->map(fn ($id): int => (int) $id)->all();
    }
}
