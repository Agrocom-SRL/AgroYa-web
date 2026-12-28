<?php

namespace App\Dominios\Flota\Infraestructura;

use App\Dominios\Flota\Contratos\DatosIntegrantesEquipo;
use App\Dominios\Flota\Contratos\LecturaIntegrantesDeEquipo;
use App\Dominios\Flota\Infraestructura\Eloquent\Equipo;

/** Lectura de los integrantes de un equipo (ver {@see LecturaIntegrantesDeEquipo}), también de uno retirado: las ofertas y los trabajos lo citan. */
final class LecturaIntegrantesDeEquipoEloquent implements LecturaIntegrantesDeEquipo
{
    public function integrantes(int $equipoId): ?DatosIntegrantesEquipo
    {
        $equipo = Equipo::withTrashed()->with('dron')->find($equipoId);

        if ($equipo === null) {
            return null;
        }

        return new DatosIntegrantesEquipo(
            equipoId: $equipo->id,
            proveedorId: $equipo->proveedor_id,
            operadorId: $equipo->operador_id,
            dronId: $equipo->dron_id,
            dronOrigen: $equipo->dron->origen->value,
        );
    }
}
