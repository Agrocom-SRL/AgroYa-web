<?php

namespace App\Dominios\Solicitudes\Aplicacion;

use App\Dominios\Indicadores\Contratos\FuenteDeAcciones;
use App\Dominios\Indicadores\Contratos\SujetoDelIndicador;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\SolicitudServicio;
use App\Dominios\Solicitudes\Infraestructura\Eloquent\Terreno;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/** Solicitudes y propiedades del cliente. */
final class AccionesParaElIndicador implements FuenteDeAcciones
{
    public function ultimaAccion(SujetoDelIndicador $sujeto): ?DateTimeInterface
    {
        if ($sujeto->clienteId === null) {
            return null;
        }

        $fechas = array_filter([
            SolicitudServicio::query()->where('cliente_id', $sujeto->clienteId)->max('created_at'),
            Terreno::query()->where('cliente_id', $sujeto->clienteId)->max('created_at'),
        ]);

        return $fechas === [] ? null : Carbon::parse(max($fechas));
    }
}
