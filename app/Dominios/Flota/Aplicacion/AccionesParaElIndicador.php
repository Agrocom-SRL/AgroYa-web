<?php

namespace App\Dominios\Flota\Aplicacion;

use App\Dominios\Flota\Infraestructura\Eloquent\Dron;
use App\Dominios\Indicadores\Contratos\FuenteDeAcciones;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/** Drones cargados por el proveedor titular. */
final class AccionesParaElIndicador implements FuenteDeAcciones
{
    public function ultimaAccion(SujetoDelIndicador $sujeto): ?DateTimeInterface
    {
        if ($sujeto->proveedorId === null) {
            return null;
        }

        $fecha = Dron::query()->where('operador_proveedor_id', $sujeto->proveedorId)->max('created_at');

        return $fecha === null ? null : Carbon::parse($fecha);
    }
}
